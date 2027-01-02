<?php

declare(strict_types=1);

namespace Lou\Bridge;

use Lou\Content\Collections;
use Lou\Content\Page;
use Lou\Content\Site;
use Lou\Content\Workspace;
use Lou\LouException;
use Lou\Support\Fs;
use Lou\Support\Keys;
use Lou\Support\Str;

/**
 * The MCP tools for one page (SPEC 9): every language in one call instead of a file per language, and what has to be
 * the same in every language (Site::SAME_KEYS) written to all of them at once. Everything goes to the assistant's
 * draft through Workspace::write, so the same file rules apply as for write_site_file, and nothing goes live before a
 * person publishes it. New pages come from create_page.
 */
final class PageTools
{
    private readonly DraftCheck $draft;

    public function __construct(private readonly Workspace $s)
    {
        $this->draft = new DraftCheck($s);
    }

    /** @param array<array-key, mixed> $args id */
    public function get(array $args): array
    {
        $id = $this->id($args);
        $root = $this->s->app()->siteDir;
        $langs = $this->s->app()->config['languages'];
        $out = ['id' => $id, 'languages' => [], 'missing_languages' => [], 'urls' => []];
        foreach ($langs as $l) {
            if (is_file($f = "$root/content/pages/$id/$l.json")) {
                $out['languages'][$l] = Fs::readJson($f);
            } else {
                $out['missing_languages'][] = $l;
            }
        }
        $site = $this->draft->site();
        foreach ($langs as $l) {
            if ($site?->page($id, $l) !== null) {
                $out['urls'][$l] = $site->path($id, $l);
            }
        }
        $template = (string) (reset($out['languages'])['template'] ?? 'page');
        $schema = Collections::load($root, $langs)->pageFields($template);
        $out['template'] = $template;
        $out['fields_schema'] = $schema === null ? null : "fields/$template.json";
        $out['same_in_every_language'] = Site::SAME_KEYS;
        $out['files'] = array_map(fn ($l) => "content/pages/$id/$l.json", array_keys($out['languages']));
        return $out;
    }

    /** @param array<array-key, mixed> $args id, languages?, all? */
    public function save(array $args): array
    {
        $id = $this->id($args);
        $app = $this->s->app();
        $root = $app->siteDir;
        $langs = $app->config['languages'];
        $languages = ToolArgs::obj($args, 'languages');
        $all = ToolArgs::obj($args, 'all');
        if ($unknown = array_diff(array_map('strval', array_keys($languages)), $langs)) {
            throw new LouException('Unknown language ' . implode(', ', $unknown) . ' (the site has ' . implode(', ', $langs) . ')');
        }
        if ($unknown = array_diff(array_map('strval', array_keys($all)), Site::SAME_KEYS)) {
            throw new LouException('all holds ' . implode(', ', Site::SAME_KEYS) . ' (what is the same in every language); unknown: ' . implode(', ', $unknown));
        }
        foreach ($languages as $lang => $data) {
            if (!is_array($data) || ($data !== [] && array_is_list($data))) {
                throw new LouException("languages.$lang must be an object such as {\"title\": \"…\", \"fields\": {…}}");
            }
            if ($unknown = Keys::unknown($data, Site::PAGE_KEYS)) {
                throw new LouException("languages.$lang: unknown key " . implode(', ', $unknown) . '. A page\'s own values go under "fields"; its keys are '
                    . implode(', ', Site::PAGE_KEYS));
            }
            // what is the same in every language is kept that way, whichever language it was sent in
            foreach (array_intersect_key($data, array_flip(Site::SAME_KEYS)) as $k => $v) {
                if (array_key_exists($k, $all) && $all[$k] !== $v) {
                    throw new LouException("\"$k\" is the same in every language of a page, and this call gives it two values. Send it once, under all.");
                }
                $all[$k] = $v;
                unset($languages[$lang][$k]);
            }
        }
        if ($languages === [] && $all === []) {
            throw new LouException('Nothing to save: send languages ({"en": {"title": "…", "fields": {…}}}) or all ({"template": "…"})');
        }
        if (isset($all['template']) && (!is_string($all['template']) || !preg_match(Collections::TEMPLATE_RE, $all['template']) || !is_file("$root/templates/{$all['template']}.php"))) {
            $have = array_map(fn ($f) => basename($f, '.php'), glob("$root/templates/*.php") ?: []);
            throw new LouException("There is no template '" . (is_scalar($all['template']) ? $all['template'] : '?') . "'. The site has: " . implode(', ', $have));
        }
        if (isset($all['parent']) && ($all['parent'] === $id || !is_string($all['parent']) || !is_dir("$root/content/pages/{$all['parent']}"))) {
            throw new LouException('parent must be the id of another page (list_page_types shows them), or null for the top level');
        }

        $existing = [];
        foreach ($langs as $l) {
            if (is_file($f = "$root/content/pages/$id/$l.json")) {
                $existing[$l] = Fs::readJson($f);
            }
        }
        $template = (string) ($all['template'] ?? reset($existing)['template'] ?? 'page');
        $schema = Collections::load($root, $langs)->pageFields($template);
        $before = $this->draft->problems();
        $files = [];
        foreach ($languages as $lang => $data) {
            $lang = (string) $lang;
            // a language the page doesn't have yet starts from what the others agree on
            $current = $existing[$lang] ?? array_intersect_key(reset($existing), array_flip(Site::SAME_KEYS));
            $fields = ToolArgs::objValue($data['fields'] ?? [], "languages.$lang.fields");
            unset($data['fields']);
            $merged = array_replace($current, $data);
            $merged['fields'] = self::merge(is_array($current['fields'] ?? null) ? $current['fields'] : [], $schema !== null ? $schema->clean($fields) : $fields);
            if ($merged['fields'] === []) {
                unset($merged['fields']);
            }
            $merged = array_filter($merged, fn ($v) => $v !== null);
            if (trim((string) ($merged['title'] ?? '')) === '') {
                throw new LouException("languages.$lang needs a title");
            }
            if (!isset($merged['slug']) && $id !== Page::HOME) {
                $merged['slug'] = Str::slug((string) $merged['title'], $id);
            }
            $files["content/pages/$id/$lang.json"] = $merged;
        }
        foreach ($all === [] ? [] : array_keys($existing + $languages) as $lang) {
            $data = $files["content/pages/$id/$lang.json"] ?? $existing[$lang];
            foreach ($all as $k => $v) {
                if ($v === null || $v === '') {
                    unset($data[$k]);
                } else {
                    $data[$k] = $v;
                }
            }
            $files["content/pages/$id/$lang.json"] = $data;
        }
        $this->draft->writeChecked($files, $before);

        $site = $this->draft->site();
        $urls = [];
        foreach ($langs as $l) {
            if ($site?->page($id, $l) !== null) {
                $urls[$l] = $site->path($id, $l);
            }
        }
        $notes = array_values(array_filter($site?->warnings() ?? [], fn ($w) => str_contains($w, "content/pages/$id/") || str_contains($w, "Page '$id'")));
        return ['ok' => true, 'id' => $id, 'urls' => $urls, 'files' => array_keys($files), 'notes' => $notes,
            'next' => 'Call build_preview to see it, then submit_for_review.'];
    }

    /** @param array<array-key, mixed> $args */
    private function id(array $args): string
    {
        $id = ToolArgs::str($args, 'id');
        if (!preg_match(Site::ID_RE, $id) || glob($this->s->app()->siteDir . "/content/pages/$id/*.json") === [] || !is_dir($this->s->app()->siteDir . "/content/pages/$id")) {
            throw new LouException("There is no page '$id' (list_page_types shows every page id; create_page adds one)");
        }
        return $id;
    }

    /**
     * Field values: null removes a field, a group (an object) is merged key by key so its other values stay, and
     * anything else, lists included, replaces what was there.
     * @param array<array-key, mixed> $current
     * @param array<array-key, mixed> $new
     * @return array<array-key, mixed>
     */
    private static function merge(array $current, array $new): array
    {
        foreach ($new as $k => $v) {
            if ($v === null) {
                unset($current[$k]);
            } elseif (is_array($v) && $v !== [] && !array_is_list($v) && is_array($current[$k] ?? null) && !array_is_list($current[$k])) {
                $current[$k] = self::merge($current[$k], $v);
            } else {
                $current[$k] = $v;
            }
        }
        return $current;
    }
}
