<?php

declare(strict_types=1);

namespace Lou\Content;

use Lou\Bridge\PathPolicy;
use Lou\Plugin\SiteOptions;
use Lou\Support\Diff;
use Lou\Support\Html;

/**
 * Describes a workspace's changed files in words a client understands, for the Review screen:
 * "About us (English): Title “About us” → “Who we are”" instead of a JSON line diff.
 *
 * Every changed file becomes one item with a group (pages, site-wide text, menu and settings, design, images),
 * a label, and for JSON content the fields that changed: added and removed values (tags stripped, shortened),
 * and for a changed text a word diff with only a few words of context around each change, so a one-letter fix
 * in a long paragraph is easy to spot. Templates,
 * stylesheets and scripts get a count of added and removed lines. The raw diffs stay available on the
 * Review screen under "Technical details".
 *
 * Texts are English; pass $tr (the admin's I18n::plain, fn (string $text, array $vars): string) to translate them.
 * The English texts are the translation keys, with {placeholders} for the parts that vary.
 */
final class ChangeList
{
    public const GROUPS = [
        'pages'  => 'Pages',
        'entries' => 'Collection entries',
        'text'   => 'Site-wide text',
        'menu'   => 'Menu and settings',
        'design' => 'Design',
        'images' => 'Images and files',
        'other'  => 'Other files',
    ];

    /** A picture's address or path that Review can show. */
    private const IMAGE_RE = '#^/assets/[^?\#]+\.(png|jpe?g|gif|webp|avif)$#i';

    private const FIELDS_SHOWN = 8;
    private const VALUE_LENGTH = 140;

    private const LANGUAGES = [
        'en' => 'English', 'hu' => 'Hungarian', 'de' => 'German', 'fr' => 'French', 'es' => 'Spanish', 'it' => 'Italian',
        'nl' => 'Dutch', 'pt' => 'Portuguese', 'pl' => 'Polish', 'cs' => 'Czech', 'sk' => 'Slovak', 'ro' => 'Romanian',
        'hr' => 'Croatian', 'sr' => 'Serbian', 'sl' => 'Slovenian', 'uk' => 'Ukrainian', 'ru' => 'Russian',
    ];

    /** Friendlier names for a page's top-level keys. */
    private const PAGE_KEYS = [
        'slug' => 'Web address', 'title' => 'Title', 'menu_label' => 'Menu label', 'description' => 'Search engine description',
        'template' => 'Layout', 'parent' => 'Parent page', 'hidden' => 'Hidden',
        'seo_title' => 'Search engine title', 'noindex' => 'Hidden from search engines', 'share_image' => 'Share image',
        'search' => 'In the site search', 'visibility' => 'On the site',
    ];

    /** How a visibility (Visibility) reads on Review; no value means live. */
    private const VISIBILITY = ['live' => 'Live', 'unlisted' => 'Only with the link', 'hidden' => 'Hidden'];

    /**
     * @param array<string, string> $diffs path => unified diff, when already computed (Workspace::diffs())
     * @param array<string, string> $names collection id => what the admin calls it ("news" → "News")
     * @return list<array{path: string, kind: string, group: string, label: string, fields: list<array{name: string, old: ?string, new: ?string, diff: ?list<array{0: string, 1: string}>}>,
     *                    more: int, rest: list<array>, lines: ?array{0: int, 1: int}, page: ?array{id: string, lang: string}}>
     * `fields` are the first FIELDS_SHOWN changed fields, `rest` the others (`more` counts them). `lines` (added, removed)
     * is set for code and other text files whose unified diff is known, so the Review screen can unfold that diff.
     */
    public static function of(ChangeSource $w, ?array $diffs = null, ?\Closure $tr = null, array $names = []): array
    {
        $c = $w->changes();
        $items = [];
        foreach ($w->changedFiles() as $path) {
            $kind = in_array($path, $c['added'], true) ? 'added' : (in_array($path, $c['deleted'], true) ? 'deleted' : 'changed');
            [$old, $new] = PathPolicy::isBinary($path) ? [null, null] : $w->versions($path);
            $item = self::item($path, $kind, $old, $new, $diffs[$path] ?? null, $tr, $names);
            if ($path === SiteOptions::FILE) {
                // also when the file is new or gone: what counts is the settings it changes, not the file
                $fields = SiteOptions::changes($w->app(), $old, $new, static fn (string $text, array $vars): string => self::say($tr, $text, $vars));
                if ($fields !== null) {
                    $item = ['kind' => 'changed', 'fields' => array_slice($fields, 0, self::FIELDS_SHOWN), 'rest' => array_slice($fields, self::FIELDS_SHOWN),
                        'more' => max(0, count($fields) - self::FIELDS_SHOWN), 'lines' => null] + $item;
                }
            }
            if (preg_match('#^content/entries/([^/]+)/([^/]+)/shared\.json$#', $path, $m)) {
                // name the entry by its title (from a language file), since shared.json has none
                foreach ([$w->app()->config['default_language'], ...$w->app()->config['languages']] as $l) {
                    [$lo, $ln] = $w->versions("content/entries/{$m[1]}/{$m[2]}/$l.json");
                    $d = json_decode((string) ($ln ?? $lo), true);
                    if (is_array($d) && is_string($d['title'] ?? null) && trim($d['title']) !== '') {
                        $item['label'] = self::say($tr, '{collection}: {title} (every language)', ['collection' => $names[$m[1]] ?? $m[1], 'title' => trim($d['title'])]);
                        break;
                    }
                }
            }
            $items[] = $item;
        }
        usort($items, fn ($a, $b) => [array_search($a['group'], array_keys(self::GROUPS), true), $a['label']]
            <=> [array_search($b['group'], array_keys(self::GROUPS), true), $b['label']]);
        return $items;
    }

    /**
     * The same changes as people see them: one block per page or entry with its fields in every language, one per
     * other thing (ChangeGroups). Pages first, uploaded pictures last.
     * @param list<array> $items of()
     * @param array<string, string> $names
     * @return list<array{key: string, title: string, badge: string, kind: string, fields: list<array>, rest: list<array>, notes: list<string>,
     *                    items: list<array>, files: list<string>, page: ?array{id: string, lang: string}, images: list<string>}>
     *         `kind` is added or deleted for a wholly new or removed page, else changed; `notes` name the languages that were
     *         added or removed; `images` are the changed pictures' paths under site/, for thumbnails
     */
    public static function blocks(ChangeSource $w, array $items, ?\Closure $tr = null, array $names = []): array
    {
        $byPath = array_column($items, null, 'path');
        $config = $w->app()->config;
        $langs = array_values(array_unique([$config['default_language'], ...$config['languages']]));
        $out = [];
        foreach (ChangeGroups::of(array_values(array_filter($w->changedFiles(), static fn (string $p): bool => isset($byPath[$p])))) as $key => $files) {
            $key = (string) $key;
            $in = array_map(static fn (string $p): array => $byPath[$p], $files);
            // the site's languages in their order, then what every language shares
            $rank = static fn (array $it): int => ($i = array_search(basename($it['path'], '.json'), $langs, true)) === false ? count($langs) : $i;
            usort($in, static fn (array $a, array $b): int => $rank($a) <=> $rank($b));
            $content = (bool) preg_match('#^(pages|entries)/([^/]+)#', $key, $m);
            $kinds = array_unique(array_column($in, 'kind'));
            $kind = count($kinds) === 1 ? $kinds[0] : 'changed';
            if ($content && $kind !== 'changed') {
                // a language added to a page (or taken away) is a change of that page, not a new page
                foreach ($langs as $l) {
                    [$old, $new] = $w->versions("content/$key/$l.json");
                    if (($kind === 'added' ? $old : $new) !== null) {
                        $kind = 'changed';
                    }
                }
            }
            $fields = $notes = $images = [];
            foreach ($in as $it) {
                $lang = preg_match('#^content/.+/([a-z]{2})\.json$#', $it['path'], $l) ? $l[1] : null;
                if ($content && $lang !== null && $kind === 'changed' && $it['kind'] !== 'changed') {
                    $notes[] = $it['kind'] === 'added' ? self::say($tr, 'Added in {language}', ['language' => self::language($lang, $tr)])
                        : self::say($tr, 'Removed in {language}', ['language' => self::language($lang, $tr)]);
                }
                foreach ([...$it['fields'], ...$it['rest']] as $f) {
                    if ($lang !== null && count($langs) > 1) {
                        $f['name'] = self::say($tr, '{field}, {language}', ['field' => $f['name'], 'language' => self::language($lang, $tr)]);
                    }
                    $fields[] = $f;
                }
                if (preg_match(self::IMAGE_RE, '/' . $it['path'])) {
                    $images[] = $it['path'];
                }
            }
            $page = null;
            foreach ($in as $it) {
                $page ??= $it['kind'] !== 'deleted' ? $it['page'] : null;
            }
            if ($page === null && $content && $kind !== 'deleted') {   // only shared fields changed
                foreach ($langs as $l) {
                    $page ??= $w->versions("content/$key/$l.json")[1] !== null ? ['id' => (string) preg_replace('#^(pages|entries)/#', '', $key), 'lang' => $l] : null;
                }
            }
            $out[] = ['key' => $key, 'title' => ChangeGroups::title($w, $key, $files, $tr, $names), 'kind' => $kind,
                'badge' => $content ? ($m[1] === 'pages' ? self::say($tr, 'Page') : ($names[$m[2]] ?? $m[2])) : self::say($tr, self::GROUPS[$in[0]['group']]),
                'fields' => array_slice($fields, 0, self::FIELDS_SHOWN), 'rest' => array_slice($fields, self::FIELDS_SHOWN),
                'notes' => $notes, 'items' => $in, 'files' => $files, 'page' => $page, 'images' => $images];
        }
        $order = array_keys(self::GROUPS);
        usort($out, static fn (array $a, array $b): int => [$a['key'] === ChangeGroups::UPLOADS, array_search($a['items'][0]['group'], $order, true), $a['title']]
            <=> [$b['key'] === ChangeGroups::UPLOADS, array_search($b['items'][0]['group'], $order, true), $b['title']]);
        return $out;
    }

    /** @return array<string, list<array>> items by group, in GROUPS order */
    public static function grouped(array $items): array
    {
        $out = [];
        foreach (array_keys(self::GROUPS) as $group) {
            $in = array_values(array_filter($items, fn ($i) => $i['group'] === $group));
            if ($in) {
                $out[$group] = $in;
            }
        }
        return $out;
    }

    /** One file: its group, label and changed fields. $old / $new: contents, null when the file does not exist on that side. */
    public static function item(string $path, string $kind, ?string $old, ?string $new, ?string $diff = null, ?\Closure $tr = null, array $names = []): array
    {
        $item = ['path' => $path, 'kind' => $kind, 'group' => self::group($path), 'label' => self::label($path, $new ?? $old, $tr, $names),
            'fields' => [], 'more' => 0, 'rest' => [], 'lines' => null,
            'page' => preg_match('#^content/(?:pages|entries)/((?:[^/]+/)?[^/]+)/([a-z]{2})\.json$#', $path, $m) ? ['id' => $m[1], 'lang' => $m[2]] : null];
        if (PathPolicy::isBinary($path)) {
            return $item;
        }
        // code.json holds HTML, which field changes would show with its tags stripped: it gets a line diff instead
        if (str_ends_with($path, '.json') && $kind === 'changed' && $path !== 'code.json') {
            $a = json_decode((string) $old, true);
            $b = json_decode((string) $new, true);
            if (is_array($a) && is_array($b)) {
                $fields = self::fieldChanges($a, $b, str_starts_with($path, 'content/pages/') || str_starts_with($path, 'content/entries/'), $tr);
                $item['fields'] = array_slice($fields, 0, self::FIELDS_SHOWN);
                $item['rest'] = array_slice($fields, self::FIELDS_SHOWN);
                $item['more'] = count($item['rest']);
                return $item;
            }
        }
        // A new or removed page / text file is described by its label alone: its raw JSON is not for the client.
        $content = str_starts_with($path, 'content/') || $path === 'menu.json';
        if ($diff !== null && ($kind === 'changed' || !$content)) {
            $add = $del = 0;
            foreach (explode("\n", $diff) as $line) {
                $add += (int) str_starts_with($line, '+');
                $del += (int) str_starts_with($line, '-');
            }
            $item['lines'] = [$add, $del];
        }
        return $item;
    }

    public static function group(string $path): string
    {
        return match (true) {
            str_starts_with($path, 'content/pages/')                            => 'pages',
            str_starts_with($path, 'content/entries/'), str_starts_with($path, 'content/terms/') => 'entries',
            str_starts_with($path, 'collections/'), str_starts_with($path, 'taxonomies/'), str_starts_with($path, 'fields/'), str_starts_with($path, 'page-types/') => 'menu',
            str_starts_with($path, 'content/')                                  => 'text',
            in_array($path, ['menu.json', 'config.json', 'config.php', 'redirects.json', 'code.json'], true) => 'menu',
            str_starts_with($path, 'templates/'), in_array($path, ['custom.css', 'theme-options.json', SiteOptions::FILE], true), (bool) preg_match('#^assets/(css|js|fonts?)/#', $path) => 'design',
            str_starts_with($path, 'assets/'), $path === 'media.json'           => 'images',
            default                                                             => 'other',
        };
    }

    /** A name for a file that a client recognises. $contents (optional) gives a page's title. */
    public static function label(string $path, ?string $contents = null, ?\Closure $tr = null, array $names = []): string
    {
        $file = basename($path);
        if (preg_match('#^content/pages/([^/]+)/([a-z]{2})\.json$#', $path, $m)) {
            $data = $contents !== null ? json_decode($contents, true) : null;
            $title = is_array($data) && is_string($data['title'] ?? null) && trim($data['title']) !== '' ? trim($data['title']) : $m[1];
            return self::say($tr, '{title} ({language})', ['title' => $title, 'language' => self::language($m[2], $tr)]);
        }
        if (preg_match('#^content/pages/([^/]+)/#', $path, $m)) {
            return self::say($tr, 'Page {page}: {file}', ['page' => $m[1], 'file' => $file]);
        }
        if (preg_match('#^content/entries/([^/]+)/([^/]+)/([a-z]{2})\.json$#', $path, $m)) {
            $data = $contents !== null ? json_decode($contents, true) : null;
            $title = is_array($data) && is_string($data['title'] ?? null) && trim($data['title']) !== '' ? trim($data['title']) : $m[2];
            return self::say($tr, '{collection}: {title} ({language})', ['collection' => $names[$m[1]] ?? $m[1], 'title' => $title, 'language' => self::language($m[3], $tr)]);
        }
        if (preg_match('#^content/entries/([^/]+)/([^/]+)/shared\.json$#', $path, $m)) {
            return self::say($tr, '{collection}: {entry}, fields shared by every language', ['collection' => $names[$m[1]] ?? $m[1], 'entry' => $m[2]]);
        }
        if (preg_match('#^content/terms/([^/]+)/([a-z]{2})\.json$#', $path, $m)) {
            return self::say($tr, 'Terms of {taxonomy} ({language})', ['taxonomy' => $m[1], 'language' => self::language($m[2], $tr)]);
        }
        if (preg_match('#^fields/([^/]+)\.json$#', $path, $m)) {
            return self::say($tr, 'Fields of pages with the template {name}', ['name' => $m[1]]);
        }
        if (preg_match('#^page-types/([^/]+)\.json$#', $path, $m)) {
            return self::say($tr, 'Page type: {name}', ['name' => $m[1]]);
        }
        if (preg_match('#^(collections|taxonomies)/([^/]+)\.json$#', $path, $m)) {
            return $m[1] === 'collections' ? self::say($tr, 'Collection settings and fields: {name}', ['name' => $m[2]])
                : self::say($tr, 'Taxonomy settings: {name}', ['name' => $m[2]]);
        }
        if (preg_match('#^content/site/([a-z]{2})\.json$#', $path, $m)) {
            return self::say($tr, 'Company details and footer ({language})', ['language' => self::language($m[1], $tr)]);
        }
        if (preg_match('#^content/strings/([a-z]{2})\.json$#', $path, $m)) {
            return self::say($tr, 'Buttons, labels and messages ({language})', ['language' => self::language($m[1], $tr)]);
        }
        return match (true) {
            $path === 'menu.json'      => self::say($tr, 'Menu'),
            \Lou\SiteConfig::isName($path) => self::say($tr, 'Site settings'),
            $path === 'redirects.json' => self::say($tr, 'Redirects'),
            $path === 'code.json'      => self::say($tr, 'Custom code (analytics, tracking)'),
            $path === 'custom.css'     => self::say($tr, 'Custom CSS (every page)'),
            $path === 'theme-options.json' => self::say($tr, 'Theme options (colours, typography…)'),
            $path === SiteOptions::FILE => self::say($tr, 'Plugin settings'),
            $path === 'templates/theme.json' => self::say($tr, 'The theme\'s list of options'),
            $path === 'media.json'     => self::say($tr, 'Media folders'),
            $path === 'templates/layout.php'           => self::say($tr, 'Template: layout (every page)'),
            str_starts_with($path, 'templates/partials/') => self::say($tr, 'Template part: {name}', ['name' => preg_replace('/\.php$/', '', substr($path, 19))]),
            str_starts_with($path, 'templates/')          => self::say($tr, 'Template: {name}', ['name' => preg_replace('/\.php$/', '', substr($path, 10))]),
            str_starts_with($path, 'assets/css/')         => self::say($tr, 'Stylesheet: {file}', ['file' => $file]),
            str_starts_with($path, 'assets/js/')          => self::say($tr, 'Script: {file}', ['file' => $file]),
            (bool) preg_match('#^assets/fonts?/#', $path) => self::say($tr, 'Font: {file}', ['file' => $file]),
            (bool) preg_match('/\.(png|jpe?g|gif|webp|avif|svg|ico)$/i', $path) => self::say($tr, 'Image: {file}', ['file' => $file]),
            (bool) preg_match('/\.(mp4|webm|ogv|mov)$/i', $path) => self::say($tr, 'Video: {file}', ['file' => $file]),
            str_starts_with($path, 'assets/uploads/')     => self::say($tr, 'File: {file}', ['file' => $file]),
            default                                       => $path,
        };
    }

    public static function language(string $code, ?\Closure $tr = null): string
    {
        return isset(self::LANGUAGES[$code]) ? self::say($tr, self::LANGUAGES[$code]) : strtoupper($code);
    }

    /** A text through the translator, or in English with its {placeholders} filled in. */
    public static function say(?\Closure $tr, string $text, array $vars = []): string
    {
        if ($tr !== null) {
            return (string) $tr($text, $vars);
        }
        return strtr($text, array_combine(array_map(fn ($k) => '{' . $k . '}', array_keys($vars)), array_map('strval', $vars)) ?: []);
    }

    /** `image` is set when old and new are pictures. @return list<array{name: string, old: ?string, new: ?string, diff: ?list<array>, image?: true}> */
    private static function fieldChanges(array $a, array $b, bool $page, ?\Closure $tr = null): array
    {
        $fa = self::flatten($a);
        $fb = self::flatten($b);
        $out = [];
        foreach (array_unique(array_merge(array_keys($fa), array_keys($fb))) as $key) {
            $old = $fa[$key] ?? null;
            $new = $fb[$key] ?? null;
            if ($old === $new || (in_array($old, [null, '', []], true) && in_array($new, [null, '', []], true))) {
                continue;   // nothing before, nothing now
            }
            if (preg_match('/^(.*)\.(width|height)$/', (string) $key, $m) && ($fa["$m[1].src"] ?? null) !== ($fb["$m[1].src"] ?? null)) {
                continue;   // comes with another picture
            }
            if ($key === 'visibility') {
                $out[] = ['name' => self::say($tr, self::PAGE_KEYS['visibility']), 'diff' => null,
                    'old' => self::say($tr, self::VISIBILITY[is_string($old) ? $old : 'live'] ?? (string) $old),
                    'new' => self::say($tr, self::VISIBILITY[is_string($new) ? $new : 'live'] ?? (string) $new)];
                continue;
            }
            if (preg_match('/^(.+)\.src$/', (string) $key, $m) && preg_match(self::IMAGE_RE, (string) ($new ?? $old)) && preg_match(self::IMAGE_RE, (string) ($old ?? $new))) {
                $out[] = ['name' => self::fieldName($m[1], $page, $tr), 'old' => $old, 'new' => $new, 'diff' => null, 'image' => true];
                continue;
            }
            $a = self::text($old, $tr);
            $b = self::text($new, $tr);
            if ($a === $b) {
                continue; // only markup or whitespace changed
            }
            $diff = $a !== null && $b !== null && is_string($old) && is_string($new) ? Diff::words($a, $b) : null;
            // a word diff helps when part of the text stayed; a full replacement reads better as old → new
            $diff = $diff && in_array(' ', array_column($diff, 0), true) ? self::context($diff) : null;
            $out[] = ['name' => self::fieldName((string) $key, $page, $tr), 'old' => self::shorten($a), 'new' => self::shorten($b), 'diff' => $diff];
        }
        return $out;
    }

    /**
     * A value path of a JSON file in plain words, as Review names changed fields: "fields.hero.title" of a page → "Hero › title".
     * Used by the conflict screen (Support\JsonMerge paths).
     */
    public static function fieldLabel(string $file, string $key, ?\Closure $tr = null): string
    {
        return self::fieldName($key, str_starts_with($file, 'content/pages/') || str_starts_with($file, 'content/entries/'), $tr);
    }

    /** A value as plain text for showing (tags stripped); null when there is no value (the key was removed). */
    public static function valueText(mixed $v, ?\Closure $tr = null): ?string
    {
        if (is_array($v) && $v !== []) {
            $parts = array_filter(array_map(fn ($x) => self::valueText($x, $tr), self::flatten($v)), fn ($x) => $x !== null && $x !== '');
            return implode(' · ', $parts);
        }
        return self::text($v, $tr);
    }

    /** @return array<string, mixed> "fields.hero.title" => value; empty arrays are kept as values */
    private static function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $key = $prefix === '' ? (string) $k : "$prefix.$k";
            if (is_array($v) && $v !== []) {
                $out += self::flatten($v, $key);
            } else {
                $out[$key] = $v;
            }
        }
        return $out;
    }

    private static function fieldName(string $key, bool $page, ?\Closure $tr = null): string
    {
        if ($page && isset(self::PAGE_KEYS[$key])) {
            return self::say($tr, self::PAGE_KEYS[$key]);
        }
        $parts = explode('.', $key);
        if ($page && $parts[0] === 'fields' && count($parts) > 1) {
            array_shift($parts);
        }
        $parts = array_map(fn ($p) => ctype_digit($p) ? self::say($tr, 'item {n}', ['n' => (int) $p + 1]) : str_replace(['_', '-'], ' ', $p), $parts);
        return ucfirst(implode(' › ', $parts));
    }

    /** A value as plain text: tags stripped (block ends become spaces), entities decoded, whitespace collapsed. */
    private static function text(mixed $v, ?\Closure $tr = null): ?string
    {
        return match (true) {
            $v === null => null,
            is_bool($v) => self::say($tr, $v ? 'yes' : 'no'),
            $v === []   => self::say($tr, '(empty)'),
            default     => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(Html::stripTags(
                (string) preg_replace('#<(br|/p|/li|/h[1-6]|/div)\b[^>]*>#i', '$0 ', (string) $v)), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
        };
    }

    private static function shorten(?string $s): ?string
    {
        return $s !== null && mb_strlen($s) > self::VALUE_LENGTH ? mb_substr($s, 0, self::VALUE_LENGTH - 1) . '…' : $s;
    }

    /**
     * Keep a few words of unchanged text around each change: the start and end of a long text are cut to
     * "…" plus the nearest words, and long unchanged stretches in the middle to "first words … last words".
     * @param list<array{0: string, 1: string}> $runs
     * @return list<array{0: string, 1: string}>
     */
    private static function context(array $runs, int $words = 6): array
    {
        $last = count($runs) - 1;
        foreach ($runs as $i => [$op, $text]) {
            if ($op !== ' ') {
                continue;
            }
            $w = preg_split('/(?<=\s)(?=\S)/u', $text) ?: [$text];
            if (count($w) <= $words * 2) {
                continue;
            }
            $head = implode('', array_slice($w, 0, $words));
            $tail = implode('', array_slice($w, -$words));
            $runs[$i][1] = match (true) {
                $i === 0 && $i === $last => $head . '…',
                $i === 0                 => '…' . $tail,
                $i === $last             => $head . '…',
                default                  => rtrim($head) . ' … ' . $tail,
            };
        }
        return $runs;
    }
}
