<?php

declare(strict_types=1);

// The docs folder is also the documentation on the website: its index (docs/README.md) is the menu there.

/** @return list<string> the pages in docs/, relative to it, without the index */
function docsPages(): array
{
    $dir = dirname(__DIR__, 2) . '/docs';
    $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
        if (str_ends_with($rel, '.md') && $rel !== 'README.md') {
            $out[] = $rel;
        }
    }
    sort($out);
    return $out;
}

test('the docs index lists every page once, with a description', function () {
    $index = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/README.md');
    preg_match_all('/^- \[([^\]]+)\]\(([^)]+)\): \S.+$/m', $index, $m);
    $listed = $m[2];
    check(count($listed) === substr_count($index, "\n- "), 'every list line is "- [Title](page.md): description"');
    sort($listed);
    check($listed === docsPages(), 'listed pages: ' . implode(', ', array_merge(array_diff($listed, docsPages()), array_diff(docsPages(), $listed))));
});

test('links and pictures in the docs point to files and headings that exist', function () {
    $dir = dirname(__DIR__, 2) . '/docs';
    $slug = static fn (string $h): string => str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{N} _-]/u', '', mb_strtolower(trim($h))));
    $broken = [];
    foreach ([...docsPages(), 'README.md'] as $page) {
        $text = (string) preg_replace(['/^```.*?^```/ms', '/`[^`\n]*`/'], '', (string) file_get_contents("$dir/$page"));
        preg_match_all('/\]\(([^)\s]+)\)/', $text, $m);
        foreach ($m[1] as $link) {
            if (preg_match('~^(https?:|mailto:)~', $link)) {
                continue;
            }
            [$path, $hash] = explode('#', $link, 2) + [1 => ''];
            $file = $path === '' ? "$dir/$page" : dirname("$dir/$page") . "/$path";
            if (!file_exists($file)) {
                $broken[] = "$page: $link";
            } elseif ($hash !== '') {
                preg_match_all('/^#+ (.+)$/m', (string) file_get_contents($file), $h);
                if (!in_array($hash, array_map($slug, $h[1]), true)) {
                    $broken[] = "$page: $link";
                }
            }
        }
    }
    check($broken === [], implode("\n", $broken));
});

test('the installation guide in the release zip links to pages that open', function () {
    $zip = (new Lou\Setup\Release(dirname(__DIR__, 2), false))->build(temp_dir(), '9.9.9', null, true);
    $z = new ZipArchive();
    check($z->open($zip) === true, 'zip opens');
    $guide = (string) $z->getFromName('lou/INSTALL.md');
    $z->close();
    check($guide !== '', 'INSTALL.md is in the zip');
    check(preg_match('~\]\((?!https?:)~', $guide) === 0, 'no relative links');
    contains($guide, 'https://github.com/Lou-CMS/Lou/blob/main/docs/running/hosting.md');
});

/** The public methods of a class that templates call, without PHP's own and the array form's. @param class-string $class @return list<ReflectionMethod> */
function docsHelpers(string $class): array
{
    return array_values(array_filter((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC),
        static fn (ReflectionMethod $m): bool => !str_starts_with($m->getName(), '__') && !str_starts_with($m->getName(), 'offset') && !$m->isStatic()));
}

/** Whether a documented call, such as image('photo', class: ''), names every optional argument. @return list<string> what is missing */
function docsMissing(string $page, string $call, ReflectionMethod $m): array
{
    if (!preg_match('/`' . preg_quote($call, '/') . '\((.*?)\)`/', $page, $found)) {
        return [$call . '()'];
    }
    $missing = [];
    foreach ($m->getParameters() as $p) {
        if ($p->isOptional() && !preg_match('/\b' . $p->getName() . ': /', $found[1])) {
            $missing[] = "$call(): " . $p->getName();
        }
    }
    return $missing;
}

test('the docs list every template helper with its arguments, and nothing else', function () {
    $page = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/reference/template-helpers.md');
    $missing = [];
    foreach (Lou\Bridge\TemplateGuard::VIEW as $name) {
        if (in_array($name, ['page', 'site', 'mode'], true)) {
            continue; // not methods: checked below
        }
        $m = new ReflectionMethod(Lou\View::class, $name);
        array_push($missing, ...docsMissing($page, '$v->' . $m->getName(), $m));
    }
    foreach (docsHelpers(Lou\Template\Item::class) as $m) {
        if (!str_contains($page, '`$item->' . $m->getName() . '(')) {
            $missing[] = '$item->' . $m->getName();
        }
    }
    foreach (['page' => Lou\Template\PageInfo::class, 'site' => Lou\Template\SiteInfo::class] as $name => $class) {
        foreach (docsHelpers($class) as $m) {
            array_push($missing, ...docsMissing($page, "\$v->$name->" . $m->getName(), $m));
        }
        foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC) as $p) {
            if (!str_contains($page, "`\$v->$name->" . $p->getName() . '`')) {
                $missing[] = "\$v->$name->" . $p->getName();
            }
        }
    }
    foreach ((new ReflectionClassConstant(Lou\Bridge\TemplateGuard::class, 'FUNCTIONS'))->getValue() as $f) {
        if (!in_array($f, ['list', 'array', 'unset', 'print', 'echo'], true) && !str_contains($page, "`$f`")) {
            $missing[] = "$f()";
        }
    }
    check($missing === [], 'not in docs/reference/template-helpers.md: ' . implode(', ', $missing));
    // the other way round: no helper that is gone, or that templates from a zip couldn't use
    preg_match_all('/`\$v->(\w+)(?=[`(])/', $page, $m);
    $gone = array_filter(array_unique($m[1]), static fn (string $n): bool => !in_array(strtolower($n), Lou\Bridge\TemplateGuard::VIEW, true));
    check($gone === [], 'not a template helper: ' . implode(', ', $gone));
});

test('the docs list every field type, file key and setting', function () {
    $const = static fn (string $class, string $name): array => (array) (new ReflectionClassConstant($class, $name))->getValue();
    $expected = [
        'field-types.md' => [...Lou\Content\Fields::TYPES, ...array_diff($const(Lou\Content\Fields::class, 'KEYS'), ['type', 'default'])],
        'files-and-settings.md' => [
            ...array_keys($const(Lou\App::class, 'DEFAULTS')), ...Lou\App::SITE_ALLOWED, ...Lou\App::SITE_KEYS, ...Lou\App::MAIL_SETTINGS,
            ...array_keys($const(Lou\Content\Seo::class, 'DEFAULTS')),
            ...Lou\Content\Site::PAGE_KEYS, ...Lou\Content\Site::LIST_KEYS, ...Lou\Content\Collections::ENTRY_KEYS,
            ...Lou\Content\Collections::SHARED_KEYS, ...$const(Lou\Content\Collection::class, 'KEYS'), ...$const(Lou\Content\Taxonomy::class, 'KEYS'),
        ],
    ];
    // Keys inside the settings: a name alone is a key, name => [...] has keys of its own. A form's keys are on the forms page.
    $inside = static function (array $map) use (&$inside): array {
        $names = [];
        foreach ($map as $k => $v) {
            $names = is_int($k) ? [...$names, $v] : [...$names, ...($k === '*' ? [] : [$k]), ...$inside($v)];
        }
        return $names;
    };
    $expected['files-and-settings.md'] = [...$expected['files-and-settings.md'], ...$inside(array_diff_key(Lou\App::SITE_KEYS_INSIDE, ['forms' => 0]))];
    $expected['../building/forms.md'] = $inside(Lou\App::SITE_KEYS_INSIDE['forms']);
    $server = ['endpoint_dir'];   // has a default, but site files can't set it
    foreach ($expected as $page => $names) {
        $text = (string) file_get_contents(dirname(__DIR__, 2) . "/docs/reference/$page");
        $missing = array_filter(array_diff(array_unique($names), $server), static fn (string $n): bool => preg_match('/[`"]' . preg_quote($n, '/') . '[`":]/', $text) !== 1);
        check($missing === [], "not in docs/reference/$page: " . implode(', ', $missing));
    }
});

test('the example site in the docs builds as written, page after page', function () {
    // docs/building/: a code block right after a line that names a file (`site/…`) is that file. Folds are extras, left out.
    $lou = dirname(__DIR__, 2);
    $root = temp_dir();
    $files = 0;
    foreach (['first-template', 'make-things-editable', 'lists-and-custom-fields', 'forms'] as $page) {
        $text = (string) preg_replace('~<details>.*?</details>~s', '', (string) file_get_contents("$lou/docs/building/$page.md"));
        preg_match_all('/^[^\n]*`(site\/[^`]+)`[^\n`]*:\n\n```\w*\n(.*?)^```/ms', $text, $m, PREG_SET_ORDER);
        foreach ($m as [, $file, $content]) {
            if (!is_dir(dirname("$root/$file"))) {
                mkdir(dirname("$root/$file"), 0777, true);
            }
            file_put_contents("$root/$file", $content);
            $files++;
            if (str_ends_with($file, '.php')) {
                $problems = Lou\Bridge\TemplateGuard::check($content, $file);
                check($problems === [], implode("\n", $problems));
            }
        }
        if ($page === 'forms') {
            Lou\Support\Fs::copyDir("$lou/plugins/forms", "$root/plugins/forms");
            (new Lou\Plugin\Manager(new Lou\App($root)))->enable('forms');
        }
        $r = (new Lou\Build\Builder(new Lou\App($root)))->build();
        check($r['warnings'] === [], "$page.md: " . implode("\n", $r['warnings']));
    }
    check($files === 25, "$files example files found");
    $html = (string) file_get_contents("$root/public/order/index.html");
    contains($html, 'name="form" value="order"');
    contains((string) file_get_contents("$root/public/news/index.html"), '<a href="/news/rye-week/">A week of rye</a>');
});
