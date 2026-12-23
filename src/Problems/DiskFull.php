<?php

declare(strict_types=1);

namespace Lou\Problems;

use Lou\Support\Fs;

/**
 * Whether a request failed because the server's disk is full or the hosting account has used up its space. SQLite can't
 * open the database then, and only says "disk I/O error", so nothing in the admin or MCP works until there is space.
 * The endpoints ask this in their last catch, to say so instead of "Something went wrong".
 */
final class DiskFull
{
    /** For assistants (MCP); the admin's page has its own, translated text. */
    public const MESSAGE = 'The server\'s disk is full, so nothing can be read or changed here until the site owner frees up space. Tell them, and try again later.';

    /** What SQLite needs to open the database, with some room. */
    private const PROBE_BYTES = 65536;

    public static function is(\Throwable $e, string $root): bool
    {
        return str_contains($e->getMessage(), 'disk is full') || self::noSpace("$root/var/.space-" . bin2hex(random_bytes(4)) . '.tmp');
    }

    /** Tries to write a small file there and removes it. False when that works, or fails for another reason. */
    public static function noSpace(string $file): bool
    {
        error_clear_last();
        $written = @file_put_contents($file, str_repeat("\0", self::PROBE_BYTES));
        $why = Fs::reason((string) (error_get_last()['message'] ?? ''));
        if (is_file($file)) {
            @unlink($file);
        }
        return $written !== self::PROBE_BYTES && str_contains($why, 'disk is full');
    }
}
