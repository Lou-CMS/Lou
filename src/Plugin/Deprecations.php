<?php

declare(strict_types=1);

namespace Lou\Plugin;

use Lou\App;
use Lou\Support\Fs;

/**
 * Templates that still use template helpers which moved into a plugin ($v->formFields() → $v->forms->fields()).
 * Lou 0.13 removed the old names: builds stop with an error naming the files, and Site health, Review and
 * Settings → Plugins show where, with a prompt for an assistant.
 */
final class Deprecations
{
    /** Old name => new call, for the messages. */
    public const HELPERS = [
        'formAttrs'  => '$v->forms->attrs',
        'formFields' => '$v->forms->fields',
        'captcha'    => '$v->forms->captcha',
    ];

    /**
     * @return list<array{file: string, line: int, old: string, new: string}> file is relative to site/
     */
    public static function find(App $app, ?string $siteDir = null): array
    {
        $dir = ($siteDir ?? $app->siteDir) . '/templates';
        $out = [];
        $pattern = '/\$v->(' . implode('|', array_keys(self::HELPERS)) . ')\s*\(/';
        foreach (is_dir($dir) ? Fs::files($dir) : [] as $rel) {
            if (!str_ends_with($rel, '.php')) {
                continue;
            }
            foreach (preg_split('/\R/', (string) file_get_contents("$dir/$rel")) ?: [] as $i => $line) {
                if (preg_match_all($pattern, $line, $m)) {
                    foreach ($m[1] as $old) {
                        $out[] = ['file' => "templates/$rel", 'line' => $i + 1, 'old' => "\$v->$old()", 'new' => self::HELPERS[$old] . '()'];
                    }
                }
            }
        }
        return $out;
    }

    /** The build's error, or none. @param list<array{file: string, line: int, old: string, new: string}> $found */
    public static function error(array $found): ?string
    {
        if (!$found) {
            return null;
        }
        $where = array_values(array_unique(array_map(static fn (array $f): string => "{$f['file']}:{$f['line']}", $found)));
        $pairs = array_values(array_unique(array_map(static fn (array $f): string => "{$f['old']} → {$f['new']}", $found)));
        return 'Old form helpers in ' . implode(', ', array_slice($where, 0, 8)) . (count($where) > 8 ? ' …' : '')
            . ': Lou 0.13 removed them. Use ' . implode(', ', $pairs) . ' (same arguments).';
    }

    /** A prompt to paste into an AI assistant connected to the site. @param list<array{file: string, line: int, old: string, new: string}> $found */
    public static function prompt(array $found): string
    {
        $files = array_values(array_unique(array_column($found, 'file')));
        return "Lou moved forms into the Forms plugin and removed the old form helpers, so this site can't be published until its templates are updated.\n"
            . "In " . implode(', ', $files) . ", replace \$v->formAttrs( with \$v->forms->attrs(, \$v->formFields( with \$v->forms->fields( "
            . "and \$v->captcha( with \$v->forms->captcha( (same arguments). Change nothing else. "
            . "Then build a preview, check that the forms still look and work the same, and submit the change for review.";
    }
}
