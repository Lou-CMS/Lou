<?php

declare(strict_types=1);

namespace Lou\Plugin\Lightbox;

use Lou\Support\Fs;

/** Which templates use the lightbox: it can't be disabled while there are any. */
final class Usage
{
    /** @return list<string> template files (relative to the templates folder) */
    public static function templates(string $dir): array
    {
        $out = [];
        foreach (is_dir($dir) ? Fs::files($dir) : [] as $rel) {
            if (str_ends_with($rel, '.php') && preg_match('/\$v\s*->\s*lightbox\s*->/', (string) file_get_contents("$dir/$rel"))) {
                $out[] = $rel;
            }
        }
        sort($out);
        return $out;
    }
}
