<?php

declare(strict_types=1);

namespace Lou\Setup;

/**
 * Remembers that this request replaced code it runs itself: Lou's (Deployer) or a plugin's (Plugin\Store).
 *
 * Classes loaded before the swap stay the old ones, and a class loaded after it comes from the new files, so the two can
 * disagree. Such a request only finishes its answer. What would run after it (Admin\Endpoint::after(), Plugin\Stub)
 * is left to the next request, which has the new code only.
 */
final class CodeSwap
{
    /** @var array<string, true> install folders whose code was replaced */
    private static array $roots = [];

    /** Called right before the swap, so this class itself is loaded from the old files. */
    public static function mark(string $root): void
    {
        self::$roots[self::key($root)] = true;
    }

    public static function happened(string $root): bool
    {
        return isset(self::$roots[self::key($root)]);
    }

    private static function key(string $root): string
    {
        return realpath($root) ?: rtrim($root, '/');
    }
}
