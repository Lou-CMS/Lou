<?php

declare(strict_types=1);

namespace Lou\Template;

use Lou\View;

/**
 * Where a template file runs: with $v and its own variables, and outside Lou\View, so a template can use what is
 * public on $v and nothing else (no $this, no private members of the View).
 */
final class Scope
{
    /** @param array<string, mixed> $__vars available in the template as variables ($v is never replaced) */
    public static function run(string $__file, array $__vars, View $v): string
    {
        extract($__vars, EXTR_SKIP);
        ob_start();
        try {
            require $__file;
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
