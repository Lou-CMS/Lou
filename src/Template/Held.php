<?php

declare(strict_types=1);

namespace Lou\Template;

/**
 * Where the objects made for templates keep Lou's own objects: beside them, not in them.
 *
 * A template can hold a PageInfo in a variable, and PHP lets any code turn an object into an array of all its
 * properties, private ones included. So an object a template can hold has only texts, numbers and lists as
 * properties, and what it needs from Lou (the site, to look up another page) is kept here, keyed by the object
 * and gone when the object is. A test checks the properties of every such class.
 */
final class Held
{
    /** @var \WeakMap<object, object>|null */
    private static ?\WeakMap $map = null;

    public static function keep(object $for, object $what): void
    {
        self::$map ??= new \WeakMap();
        self::$map[$for] = $what;
    }

    public static function by(object $for): object
    {
        return self::$map[$for] ?? throw new \LogicException('Nothing is kept for this object');
    }
}
