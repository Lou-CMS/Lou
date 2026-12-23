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
    public static function titles(Workspace $w, ?\Closure $tr = null, array $names = []): array
    {
        $langs = $w->app()->config['languages'];
        $langs = array_unique([$w->app()->config['default_language'], ...$langs]);
        $content = $rest = [];
        $groups = self::of($w->changedFiles());
        foreach ($groups as $key => $files) {
            $key = (string) $key;
            if ($key === 'pages/' . Page::HOME) {
                $content[] = $tr !== null ? (string) $tr('Home page', []) : 'Home page';
                continue;
            }
            if (preg_match('#^(pages|entries)/#', $key)) {
                $title = basename($key);
                foreach ($langs as $l) {
                    [$old, $new] = $w->versions("content/$key/$l.json");
                    $data = json_decode((string) ($new ?? $old), true);
                    if (is_array($data) && is_string($data['title'] ?? null) && trim($data['title']) !== '') {
                        $title = trim($data['title']);
                        break;
                    }
                }
                $content[] = $title;
            } elseif ($key !== self::UPLOADS) {
                $rest[] = ChangeList::label($files[0], null, $tr, $names);
            }
        }
        if ($content === [] && isset($groups[self::UPLOADS])) {
            $rest[] = $tr !== null ? (string) $tr('Images and files', []) : 'Images and files';
        }
        return [...$content, ...$rest];
    }
}
