<?php

declare(strict_types=1);

namespace Lou\Bridge;

use Lou\LouException;

/** Reads the arguments of an assistant's tool call, with an error the assistant can act on when one is missing or has the wrong shape. */
final class ToolArgs
{
    /** @param array<array-key, mixed> $args */
    public static function str(array $args, string $k): string
    {
        $v = $args[$k] ?? null;
        if (!is_string($v) || trim($v) === '') {
            throw new LouException("Missing argument '$k'");
        }
        return trim($v);
    }

    /** @param array<array-key, mixed> $args */
    public static function opt(array $args, string $k): ?string
    {
        $v = $args[$k] ?? null;
        return is_scalar($v) && trim((string) $v) !== '' ? trim((string) $v) : null;
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array<array-key, mixed>
     */
    public static function obj(array $args, string $k): array
    {
        return self::objValue($args[$k] ?? [], $k);
    }

    /**
     * An object argument; a JSON string holding one is accepted too (some clients send that).
     * @return array<array-key, mixed>
     */
    public static function objValue(mixed $v, string $what): array
    {
        if (is_string($v) && str_starts_with(ltrim($v), '{')) {
            $v = json_decode($v, true);
        }
        if (!is_array($v) || ($v !== [] && array_is_list($v))) {
            throw new LouException("$what must be an object");
        }
        return $v;
    }
}
