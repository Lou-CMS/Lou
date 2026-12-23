<?php

declare(strict_types=1);

namespace Lou\Content;

/**
 * Changed files grouped into what a person changed: a page or an entry is one change, however many languages and shared
 * fields it is stored in. The dashboard, the top bar's "Draft: 2 changes" and Review count these.
 */
final class ChangeGroups
{
    /** Pictures and files that were uploaded, and their folders in Media: they usually come with a page that uses them. */
    public const UPLOADS = 'uploads';

    /**
     * @param list<string> $files paths under site/
     * @return array<string, list<string>> "pages/about", "entries/news/open-day", "site", "strings", "terms/topic", UPLOADS, or
     *         the path itself => its files
     */
    public static function of(array $files): array
    {
        $out = [];
        foreach ($files as $path) {
            $key = match (true) {
                (bool) preg_match('#^content/(pages/[^/]+|entries/[^/]+/[^/]+|terms/[^/]+|site|strings)/#', $path, $m) => $m[1],
                str_starts_with($path, 'assets/uploads/'), $path === 'media.json' => self::UPLOADS,
                default => $path,
            };
            $out[$key][] = $path;
        }
        return $out;
    }

    /** @param list<string> $files */
    public static function count(array $files): int
    {
        $groups = self::of($files);
        $content = array_filter(array_keys($groups), static fn ($k): bool => (bool) preg_match('#^(pages|entries)/|^site$#', (string) $k));
        return count($groups) - ($content !== [] && isset($groups[self::UPLOADS]) ? 1 : 0);
    }

    /**
     * What the changes are called, for a one-line summary: page and entry titles first, then the rest.
     * @param array<string, string> $names collection id => what the admin calls it (ChangeList::of())
     * @return list<string>
     */
    public static function titles(ChangeSource $w, ?\Closure $tr = null, array $names = []): array
    {
        $content = $rest = [];
        $groups = self::of($w->changedFiles());
        foreach ($groups as $key => $files) {
            if (preg_match('#^(pages|entries)/#', (string) $key)) {
                $content[] = self::title($w, (string) $key, $files, $tr, $names);
            } elseif ($key !== self::UPLOADS) {
                $rest[] = self::title($w, (string) $key, $files, $tr, $names);
            }
        }
        if ($content === [] && isset($groups[self::UPLOADS])) {
            $rest[] = self::title($w, self::UPLOADS, [], $tr);
        }
        return [...$content, ...$rest];
    }

    /**
     * What one group is called: the title of its page or entry (in the default language if it has one), else what the file is.
     * @param list<string> $files
     * @param array<string, string> $names
     */
    public static function title(ChangeSource $w, string $key, array $files, ?\Closure $tr = null, array $names = []): string
    {
        if (preg_match('#^(pages|entries)/#', $key)) {
            if ($key === 'pages/' . Page::HOME) {
                return ChangeList::say($tr, 'Home page');
            }
            $config = $w->app()->config;
            foreach (array_unique([$config['default_language'], ...$config['languages']]) as $l) {
                [$old, $new] = $w->versions("content/$key/$l.json");
                $data = json_decode((string) ($new ?? $old), true);
                if (is_array($data) && is_string($data['title'] ?? null) && trim($data['title']) !== '') {
                    return trim($data['title']);
                }
            }
            return basename($key);
        }
        return match ($key) {
            self::UPLOADS => ChangeList::say($tr, 'Images and files'),
            'site'        => ChangeList::say($tr, 'Company details and footer'),
            'strings'     => ChangeList::say($tr, 'Buttons, labels and messages'),
            default       => ChangeList::label($files[0] ?? $key, null, $tr, $names),
        };
    }
}
