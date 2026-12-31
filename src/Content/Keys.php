<?php

declare(strict_types=1);

namespace Lou\Content;

/** Reports the keys of a content or settings file that Lou doesn't know, with the known key a typo most likely meant. */
final class Keys
{
    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $known
     * @return list<string> one piece of text per unknown key, such as `"tempalte" (did you mean "template"?)`
     */
    public static function unknown(array $data, array $known): array
    {
        $out = [];
        foreach (array_diff(array_map('strval', array_keys($data)), $known) as $key) {
            $near = self::near($key, $known);
            $out[] = '"' . $key . '"' . ($near !== null ? " (did you mean \"$near\"?)" : '');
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
