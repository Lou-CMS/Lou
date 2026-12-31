<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

/** The folder a place keeps its copies in, as typed by the admin. */
final class RemoteFolder
{
    /** Whether a typed folder makes sense: / between names, no way up, nothing invisible. */
    public static function valid(string $folder): bool
    {
        return !str_contains($folder, '\\') && !preg_match('/[\x00-\x1f\x7f]/', $folder) && !in_array('..', explode('/', $folder), true);
    }

    /** "/a//b/" → "/a/b"; "" stays "" (where the login starts). */
    public static function clean(string $folder): string
    {
        $folder = (string) preg_replace('#/+#', '/', trim($folder));
        return $folder === '/' ? '/' : rtrim($folder, '/');
    }

    /** The folder's names, each made safe for a web address: "/my files/x" → "my%20files/x". */
    public static function encoded(string $folder): string
    {
        return implode('/', array_map('rawurlencode', array_values(array_filter(explode('/', $folder), static fn (string $p): bool => $p !== ''))));
    }
}
