<?php

declare(strict_types=1);

namespace Lou\Support;

/**
 * Reports the keys of a content or settings file that Lou doesn't know, with the known key a typo most likely meant.
 * A key that starts with "x-" is the site's own (a note, or something its own tools read): Lou never reports it.
 */
final class Keys
{
    /** What a site's own keys start with. */
    public const OWN = 'x-';

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $known
     * @return list<string> one piece of text per unknown key, such as `"tempalte" (did you mean "template"?)`
     */
    public static function unknown(array $data, array $known, string $path = ''): array
    {
        $out = [];
        foreach (array_diff(array_map('strval', array_keys($data)), $known) as $key) {
            if (str_starts_with($key, self::OWN)) {
                continue;
            }
            $near = self::near($key, $known);
            $out[] = '"' . $path . $key . '"' . ($near !== null ? " (did you mean \"$near\"?)" : '');
        }
        return $out;
    }

    /**
     * The unknown keys below the top level, by a map of what may be inside what: a name alone is a key Lou doesn't
     * look into, `name => [...]` a key with keys of its own, and `'*' => [...]` stands for any name (a form's id).
     * Lists (numbered items) are not looked into.
     * @param array<array-key, mixed> $data
     * @param array<array-key, mixed> $inside
     * @return list<string> like unknown(), with the place in front: `"seo.title_patern" (did you mean "title_pattern"?)`
     */
    public static function unknownInside(array $data, array $inside, string $path = ''): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $key = (string) $key;
            $below = $inside[$key] ?? $inside['*'] ?? null;
            if (is_array($below) && is_array($value) && !array_is_list($value) && !str_starts_with($key, self::OWN)) {
                $known = array_map(fn ($k, $v) => is_int($k) ? (string) $v : $k, array_keys($below), $below);
                array_push($out, ...(isset($below['*']) ? [] : self::unknown($value, $known, "$path$key.")), ...self::unknownInside($value, $below, "$path$key."));
            }
        }
        return $out;
    }

    /** The known key a typo most likely meant: at most two letters away, and never a guess for a very short key. */
    private static function near(string $key, array $known): ?string
    {
        $best = null;
        $bestDistance = 3;
        $key = strtolower(substr($key, 0, 64));
        foreach ($known as $k) {
            $d = levenshtein($key, $k);
            if ($d < $bestDistance && $d < max(strlen($key), strlen($k)) / 2) {
                [$best, $bestDistance] = [$k, $d];
            }
        }
        return $best;
    }
}
