<?php

declare(strict_types=1);

namespace Lou\Template;

use Lou\Content\Page;
use Lou\Content\Site;
use Lou\View;

/**
 * The site and page a View renders, for Lou's own code and plugins' template helpers (Plugin\Context::site()).
 * Lou\View has no public member that hands these out, so nothing a template can reach from $v leads here.
 */
final class Internals
{
    public static function site(View $v): Site
    {
        return self::read($v, 'theSite');
    }

    public static function page(View $v): Page
    {
        return self::read($v, 'thePage');
    }

    private static function read(View $v, string $name): mixed
    {
        static $read = null;
        $read ??= \Closure::bind(static fn (View $v, string $name): mixed => $v->$name, null, View::class);
        return $read($v, $name);
    }
}
