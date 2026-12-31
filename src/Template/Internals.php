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

    /**
     * A field helper of the View, run on a list item's fields (Template\Item): $item->text('lead').
     * @param array<string, mixed> $fields
     * @param list<mixed> $args
     */
    public static function onItem(View $v, array $fields, string $helper, array $args): mixed
    {
        static $call = null;
        $call ??= \Closure::bind(static fn (View $v, array $fields, string $helper, array $args): mixed => $v->onItem($fields, $helper, $args), null, View::class);
        return $call($v, $fields, $helper, $args);
    }

    private static function read(View $v, string $name): mixed
    {
        static $read = null;
        $read ??= \Closure::bind(static fn (View $v, string $name): mixed => $v->$name, null, View::class);
        return $read($v, $name);
    }
}
