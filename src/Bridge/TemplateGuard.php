<?php

declare(strict_types=1);

namespace Lou\Bridge;

use Lou\Template\Item;
use Lou\Template\PageInfo;
use Lou\Template\SiteInfo;

/**
 * Static check for PHP written by an LLM (templates, site/config.php). Template PHP runs on the server
 * at build time, so only a small, safe subset is allowed:
 *   - functions from an allowlist (string, array, math, date, escaping); no callables, no I/O
 *   - method/property access only on $v (the View helper), and only the members listed below: the helpers of
 *     Lou\View meant for templates, what Template\PageInfo ($v->page, $v->site->page()) and Template\SiteInfo
 *     ($v->site) have, and an enabled plugin's helpers ($v->forms->fields()). Lou's own machinery (the build,
 *     config, server paths) can't be reached from $v, and what isn't listed is refused all the same
 *   - on any other variable only the helpers of a list item, as calls: foreach ($v->entries() as $post) and then
 *     $post->title(), $post->text('lead') (the public methods of Template\Item). A variable can hold nothing
 *     else that has methods
 *   - $v itself is only ever used as $v->…: it can't be assigned, looped into, passed on or printed. The same
 *     goes for a plugin's helpers ($v->forms->fields() is a call; $v->forms alone is refused), and there is no
 *     try/catch: a template never holds an object from inside Lou. What it may hold ($v->page, a page from
 *     $v->site->page()) has only texts and lists in it, private properties included (Template\Held)
 *   - no namespace-relative names (namespace\system() would call \system())
 *   - no pipe operator (PHP 8.5+): 'x' |> 'system' calls a function without naming it in a call
 *   - no eval, include/require, backticks, variable functions/variables, static calls, `new`, superglobals
 *
 * @return list<string> problems (empty = OK)
 */
final class TemplateGuard
{
    private const FUNCTIONS = [
        // strings
        'strlen', 'mb_strlen', 'substr', 'mb_substr', 'strtolower', 'strtoupper', 'mb_strtolower', 'mb_strtoupper',
        'ucfirst', 'lcfirst', 'ucwords', 'trim', 'ltrim', 'rtrim', 'str_contains', 'str_starts_with', 'str_ends_with',
        'str_replace', 'str_pad', 'str_repeat', 'sprintf', 'number_format', 'nl2br', 'htmlspecialchars', 'strip_tags',
        'wordwrap', 'implode', 'explode', 'join', 'strpos', 'mb_strpos', 'str_word_count', 'strrev', 'sprintf',
        'urlencode', 'rawurlencode',
        // arrays
        'count', 'array_slice', 'array_chunk', 'array_keys', 'array_values', 'array_merge', 'array_reverse', 'in_array',
        'array_key_exists', 'array_key_first', 'array_key_last', 'array_column', 'array_combine', 'array_flip',
        'array_unique', 'array_sum', 'array_fill', 'range', 'min', 'max', 'is_array', 'is_string', 'is_int',
        'is_numeric', 'is_bool', 'isset', 'empty', 'sort', 'rsort', 'ksort', 'krsort', 'asort', 'arsort',
        // math / types / dates
        'round', 'floor', 'ceil', 'abs', 'intval', 'floatval', 'boolval', 'strval', 'date', 'gmdate', 'time', 'mktime',
        'checkdate',
        // language constructs that tokenize as calls
        'list', 'array', 'unset', 'print', 'echo',
    ];

    /**
     * The members of Lou\View a template may use (lower case). A public member of Lou\View that isn't here is
     * refused, so a new helper has to be added to this list on purpose (a test compares the two).
     */
    public const VIEW = [
        'layout', 'content', 'partial', 'field', 'has', 'text', 'html', 'raw', 'editable', 'item', 'image', 'img', 'markup',
        'video', 'file', 'filesize', 'filetype', 'embed', 'scripts', 'search', 'searchresults', 'lang', 'title',
        'description', 'metatitle', 'head', 'e', 'global', 'editableglobal', 'hasglobal', 'globalimage', 't', 'url',
        'absoluteurl', 'feed', 'option', 'asset', 'menu', 'children', 'entries', 'pagination', 'terms', 'term', 'entry',
        'related', 'prev', 'next', 'date', 'dateof', 'alternates', 'seolinks', 'mode', 'page', 'site',
    ];

    /** The helpers of Lou\View that return one list item (Template\Item) or null: $v->next()?->title(). */
    private const ONE_ITEM = ['entry', 'prev', 'next', 'term'];

    private const SUPERGLOBALS = ['$_GET', '$_POST', '$_SERVER', '$_COOKIE', '$_FILES', '$_ENV', '$_REQUEST', '$_SESSION', '$GLOBALS'];

    /** @return list<string> */
    public static function check(string $code, string $file = 'template'): array
    {
        try {
            $tokens = \PhpToken::tokenize($code, TOKEN_PARSE);
        } catch (\ParseError $e) {
            return ["$file: PHP syntax error on line {$e->getLine()}: {$e->getMessage()}"];
        }
        $problems = [];
        $significant = array_values(array_filter($tokens, fn (\PhpToken $t) => !$t->isIgnorable()));
        $n = count($significant);
        for ($i = 0; $i < $n; $i++) {
            $t = $significant[$i];
            $prev = $significant[$i - 1] ?? null;
            $next = $significant[$i + 1] ?? null;
            $line = $t->line;
            $bad = static function (string $what) use (&$problems, $file, $line): void {
                $problems[] = "$file:$line: $what is not allowed in templates";
            };

            if ($t->is([T_EVAL, T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE, T_GOTO, T_HALT_COMPILER, T_NEW,
                T_GLOBAL, T_STATIC, T_FUNCTION, T_FN, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_DECLARE, T_NAMESPACE, T_USE,
                T_DOUBLE_COLON, T_EXIT, T_THROW, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $bad("'" . $t->text . "'");
            } elseif ($t->is([T_TRY, T_CATCH, T_FINALLY])) {
                // a caught error is an object from inside Lou (its trace names server paths, and more)
                $bad("'" . $t->text . "' (a template can't catch errors: a failing helper stops the build with its message)");
            } elseif ($t->is(T_NAME_RELATIVE)) {
                // namespace\foo resolves to \foo in a template, so it would slip past the function list
                $bad("namespace-relative name '" . $t->text . "'");
            } elseif ($t->text === '|>') {
                // compared as text: T_PIPE only exists since PHP 8.5 (older versions refuse it as a syntax error)
                $bad('the pipe operator (|>)');
            } elseif ($t->text === '`') {
                $bad('backtick shell execution');
            } elseif ($t->is(T_VARIABLE) && in_array($t->text, self::SUPERGLOBALS, true)) {
                $bad($t->text);
            } elseif ($t->text === '$' && $next !== null && ($next->is(T_VARIABLE) || $next->text === '{')) {
                $bad('variable variables');
            } elseif ($t->is(T_VARIABLE) && $next?->text === '(') {
                $bad('calling a variable as a function');
            } elseif ($t->text === '(' && $prev !== null && self::callsAValue($prev)) {
                // 'system'(), ('sys' . 'tem')(), $a[0](), "{$f}"(), $v->field('f')(): a call whose callee is a value
                $bad('calling a string, array element or expression as a function');
            } elseif ($t->is(T_ELLIPSIS) && $prev?->text === '(' && $next?->text === ')') {
                $bad('first-class callables (...)');
            } elseif ($t->is([T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED]) && $next?->text === '('
                && !($prev !== null && $prev->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]))) {
                $name = strtolower(ltrim($t->text, '\\'));
                if (!in_array($name, self::FUNCTIONS, true)) {
                    $bad("function $name()");
                }
            } elseif ($t->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
                // property/method access must hang off a chain rooted at $v, and name a member meant for templates
                $chain = self::chain($significant, $i);
                $after = $significant[$i + 2] ?? null;
                // $post->title(): a helper of a list item, on a variable that holds one (foreach ($v->entries() as $post))
                $onItem = $chain === null && $prev !== null && $prev->is(T_VARIABLE) && !in_array($prev->text, ['$v', '$this'], true);
                if ($onItem && $next !== null && $next->is(T_STRING)) {
                    if (!in_array(strtolower($next->text), self::itemHelpers(), true) || $after?->text !== '(') {
                        $bad("->{$next->text} on {$prev->text} (a list item has helpers such as {$prev->text}->title(), ->url(), ->text('field'); nothing else has ->)");
                    }
                } elseif ($chain === null) {
                    $bad('-> on anything other than $v or a list item');
                }
                if ($next !== null && !$next->is(T_STRING)) {
                    $bad('dynamic property or method names');
                } elseif ($next !== null && strtolower($next->text) === 'app') {
                    $bad('->app (Lou\'s configuration and server paths)');
                } elseif ($next !== null && $chain !== null) {
                    $why = self::member($chain, $next->text, $after !== null && $after->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]), $after?->text === '(');
                    if ($why !== null) {
                        $bad($why);
                    }
                }
            } elseif ($t->is(T_VARIABLE) && $t->text === '$v' && !($next !== null && $next->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]))) {
                // $v = …, foreach (… as $v), [$v], print_r($v): $v would stop being the View, or hand all of it on
                $bad('$v on its own (use it only as $v->…)');
            } elseif ($t->is(T_STRING) && in_array(strtolower($t->text), ['assert', 'create_function'], true)) {
                $bad($t->text);
            } elseif ($t->is([T_FILE, T_DIR, T_LINE, T_CLASS_C, T_FUNC_C, T_METHOD_C, T_NS_C, T_TRAIT_C])) {
                $bad($t->text . ' (it would print server paths)');
            } elseif ($t->is([T_STRING, T_NAME_FULLY_QUALIFIED]) && !($prev !== null && $prev->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]))
                && preg_match('/^\\\\?(PHP_(?!EOL$|INT_|FLOAT_|ROUND_)|DEFAULT_INCLUDE_PATH$|PEAR_|DIRECTORY_SEPARATOR$|PATH_SEPARATOR$)/i', $t->text)) {
                $bad($t->text . ' (it would show server details)');
            }
        }
        return array_values(array_unique($problems));
    }

    /**
     * Whether a "(" right after $prev would call the value $prev ends (a string, an array element, the result of
     * an expression or call) rather than open a group or a named call. Named calls are checked by name elsewhere.
     */
    private static function callsAValue(\PhpToken $prev): bool
    {
        return in_array($prev->text, [')', ']', '}', '"'], true)
            || $prev->is([T_CONSTANT_ENCAPSED_STRING, T_END_HEREDOC, T_VARIABLE]);
    }

    /**
     * The member names between $v and the `->` at $i, nearest last: [] right after $v, ['site'] in $v->site->…,
     * ['site', 'page'] in $v->site->page('a', 'en')?->…. Null when the chain doesn't start at $v. Walks back over
     * `->name`, `?->name`, `(...)` and `[...]`.
     * @param list<\PhpToken> $tokens
     * @return list<string>|null
     */
    private static function chain(array $tokens, int $i): ?array
    {
        $names = [];
        $j = $i - 1;
        while ($j >= 0) {
            $t = $tokens[$j];
            if ($t->text === ')' || $t->text === ']') {
                $depth = 0;
                for (; $j >= 0; $j--) {
                    $c = $tokens[$j]->text;
                    if ($c === ')' || $c === ']') {
                        $depth++;
                    } elseif ($c === '(' || $c === '[') {
                        if (--$depth === 0) {
                            break;
                        }
                    }
                }
                $j--;
                continue;
            }
            if ($t->is(T_STRING) && $j > 0 && $tokens[$j - 1]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
                array_unshift($names, strtolower($t->text));
                $j -= 2;
                continue;
            }
            return $t->is(T_VARIABLE) && $t->text === '$v' ? $names : null;
        }
        return null;
    }

    /**
     * Why $name may not follow the chain (see chain()), or null when it may. $arrow: another -> comes right after it;
     * $call: a ( does.
     * @param list<string> $chain
     */
    private static function member(array $chain, string $name, bool $arrow, bool $call = false): ?string
    {
        $n = strtolower($name);
        if (str_starts_with($n, '__')) {
            return "->$name (magic methods)";
        }
        $internal = "->$name (Lou's own machinery, not a template helper)";
        if ($chain === []) {
            if ($n === 'site' && !$arrow) {
                return '$v->site on its own (templates may use $v->site->page() and $v->site->globals())';
            }
            if (in_array($n, self::VIEW, true)) {
                return null;
            }
            if (self::viewHas($name)) {
                return $internal;
            }
            // a name Lou\View doesn't have is a plugin's helpers ($v->forms), looked up when the template runs. They
            // are an object from inside Lou, so a template calls them where it stands and never keeps or passes them
            return $arrow ? null : '$v->' . $name . " on its own (a plugin's helpers are called as \$v->" . $name . '->helper())';
        }
        return match (true) {
            // $v->site and $v->page are small read-only objects made for templates: all they have is allowed
            $chain === ['site'] => in_array($n, self::members(SiteInfo::class), true) ? null : $internal,
            $chain === ['page'], $chain === ['site', 'page'] => in_array($n, self::members(PageInfo::class), true) ? null : $internal,
            // $v->next()?->title(): the helpers that return one list item (or null)
            count($chain) === 1 && in_array($chain[0], self::ONE_ITEM, true)
                => $call && in_array($n, self::itemHelpers(), true) ? null : "->$name after \$v->" . $chain[0] . '() (a list item has helpers such as ->title(), ->url(), ->text(\'field\'))',
            // $v->forms->fields(): one call into a plugin's helpers, which are written for templates
            count($chain) === 1 && !in_array($chain[0], self::VIEW, true) && !self::viewHas($chain[0])
                => $call ? null : "->$name after \$v->" . $chain[0] . " without calling it (a plugin's helpers are methods: \$v->" . $chain[0] . "->$name())",
            default => "->$name after \$v->" . implode('->', $chain) . ' (helpers return text and lists, not objects)',
        };
    }

    /**
     * The public members of a class made for templates (Template\SiteInfo, Template\PageInfo), lower case.
     * @param class-string $class
     * @return list<string>
     */
    public static function members(string $class): array
    {
        static $cache = [];
        if (!isset($cache[$class])) {
            $r = new \ReflectionClass($class);
            $names = [];
            foreach ([...$r->getMethods(\ReflectionMethod::IS_PUBLIC), ...$r->getProperties(\ReflectionProperty::IS_PUBLIC)] as $m) {
                if (!str_starts_with($m->getName(), '__') && !$m->isStatic()) {
                    $names[] = strtolower($m->getName());
                }
            }
            $cache[$class] = array_values(array_unique($names));
        }
        return $cache[$class];
    }

    /**
     * What a template may call on a list item (Template\Item): its public methods, without the array form's own.
     * @return list<string>
     */
    public static function itemHelpers(): array
    {
        return array_values(array_filter(self::members(Item::class), static fn (string $n): bool => !str_starts_with($n, 'offset')));
    }

    private static function viewHas(string $name): bool
    {
        return method_exists(\Lou\View::class, $name) || property_exists(\Lou\View::class, $name)
            || property_exists(\Lou\View::class, strtolower($name));
    }
}
