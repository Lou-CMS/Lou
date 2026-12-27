<?php

declare(strict_types=1);

namespace Lou\Plugin;

use Lou\App;
use Lou\LouException;
use Lou\Support\Fs;

/**
 * Plugin settings that belong to the site rather than to the server: how something looks, never where data goes, a
 * limit or a secret. A plugin declares them (Registry::siteOptions()); everything it doesn't declare stays a server
 * setting (Context::settings()) that only its own admin page can change.
 *
 * The values are in site/plugin-options.json ({"lightbox": {"slide": false}}), so people and assistants change them in
 * a draft, see them in the preview and publish them on Review. An option the file doesn't set has the value saved in
 * var/settings.json before the plugin declared it, else its default. Values of plugins that are off, and values a
 * plugin doesn't know, are ignored and kept.
 */
final class SiteOptions
{
    public const FILE = 'plugin-options.json';
    private const ID = '/^[a-z][a-z0-9_-]{0,39}$/';

    /**
     * Checks a plugin's declaration: on/off options have a bool default, the others a list of choices.
     * @param array<string, mixed> $defs
     * @return array<string, array{label: string, default: bool|string, choices: array<string, string>}>
     */
    public static function declare(array $defs): array
    {
        $out = [];
        foreach ($defs as $key => $d) {
            $label = is_array($d) ? ($d['label'] ?? null) : null;
            $default = is_array($d) ? ($d['default'] ?? null) : null;
            $choices = is_array($d) ? ($d['choices'] ?? []) : null;
            $ok = preg_match(self::ID, (string) $key) && is_string($label) && is_array($choices)
                && ($choices === [] ? is_bool($default) : is_string($default) && isset($choices[$default]));
            foreach ($ok ? $choices : [] as $id => $text) {
                $ok = $ok && is_string($id) && preg_match(self::ID, $id) && is_string($text);
            }
            if (!$ok) {
                throw new LouException("The site option '$key' needs a label and a default: true or false, or one of its choices");
            }
            $out[$key] = ['label' => $label, 'default' => $default, 'choices' => $choices];
        }
        return $out;
    }

    /** @param array{label: string, default: bool|string, choices: array<string, string>} $def */
    private static function valid(array $def, mixed $value): bool
    {
        return $def['choices'] === [] ? is_bool($value) : is_string($value) && isset($def['choices'][$value]);
    }

    /** The whole file of a site folder; [] when there is none. @return array<string, mixed> */
    public static function read(string $siteDir): array
    {
        $file = "$siteDir/" . self::FILE;
        return is_file($file) ? Fs::readJson($file) : [];
    }

    /**
     * The options in force: the site's value, else the server's older one, else the default.
     * @param array<string, array{label: string, default: bool|string, choices: array<string, string>}> $defs
     * @param array<string, mixed> $server the plugin's Context::settings()
     * @return array<string, bool|string>
     */
    public static function values(array $defs, array $server, mixed $site): array
    {
        $out = [];
        foreach ($defs as $key => $def) {
            $out[$key] = $def['default'];
            foreach ([$server, is_array($site) ? $site : []] as $from) {
                if (self::valid($def, $from[$key] ?? null)) {
                    $out[$key] = $from[$key];
                }
            }
        }
        return $out;
    }

    /**
     * The file's content after choosing $input for one plugin: only what differs from the value without the file.
     * @param array<string, mixed> $file
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function choose(array $file, Context $c, array $input): array
    {
        $id = $c->plugin->id;
        $defs = $c->siteOptionDefs();
        $base = self::values($defs, $c->settings(), []);
        $mine = is_array($file[$id] ?? null) ? $file[$id] : [];
        foreach ($input as $key => $value) {
            if (!isset($defs[$key]) || !self::valid($defs[$key], $value)) {
                throw new LouException('The plugin has no such option');
            }
            unset($mine[$key]);
            if ($value !== $base[$key]) {
                $mine[$key] = $value;
            }
        }
        ksort($mine);
        unset($file[$id]);
        if ($mine !== []) {
            $file[$id] = $mine;
        }
        ksort($file);
        return $file;
    }

    /** Problems with the file's shape, whatever plugins are on (empty = OK). @return list<string> */
    public static function check(string $content): array
    {
        $data = json_decode($content);
        $ok = $data instanceof \stdClass;
        foreach ($ok ? get_object_vars($data) : [] as $id => $options) {
            $ok = $ok && preg_match('/^[a-z][a-z0-9-]*$/', (string) $id) && $options instanceof \stdClass;
            foreach ($ok ? get_object_vars($options) : [] as $key => $value) {
                $ok = $ok && preg_match(self::ID, (string) $key) && (is_bool($value) || (is_string($value) && preg_match(self::ID, $value)));
            }
        }
        return $ok ? [] : [self::FILE . ' holds plugin => {option: true, false or one of its choices}, e.g. {"lightbox": {"loop": false}}'];
    }

    /**
     * Refuses values no enabled plugin declares, for a file an assistant writes. What the draft already had may stay,
     * such as the options of a plugin that is off.
     * @param array<string, mixed> $before
     * @return list<string>
     */
    public static function undeclared(App $app, array $before, string $content): array
    {
        $all = Plugins::of($app)->registry()->siteOptionDefs();
        $out = [];
        foreach ((array) json_decode($content, true) as $id => $options) {
            foreach ((array) $options as $key => $value) {
                if (is_array($before[$id] ?? null) && array_key_exists($key, $before[$id]) && $before[$id][$key] === $value) {
                    continue;
                }
                $def = $all[$id][$key] ?? null;
                if ($def === null) {
                    $open = array_keys($all[$id] ?? []);
                    $out[] = self::FILE . ": '$id.$key' is not a setting assistants can change" . ($open !== [] ? " ($id has: " . implode(', ', $open) . ')'
                        : '. An administrator can change plugin settings in the admin') . '.';
                } elseif (!self::valid($def, $value)) {
                    $out[] = self::FILE . ": '$id.$key' must be " . ($def['choices'] === [] ? 'true or false' : 'one of: ' . implode(', ', array_keys($def['choices']))) . '.';
                }
            }
        }
        return $out;
    }

    /**
     * For describe_site: every option assistants can change, with its value in the draft and the values it takes.
     * @return array<string, array<string, array{label: string, value: bool|string, allowed: list<bool|string>}>>
     */
    public static function describe(App $app, App $draft): array
    {
        $plugins = Plugins::of($app);
        $out = [];
        foreach ($plugins->registry()->siteOptionDefs() as $id => $defs) {
            $values = $plugins->context($id)?->siteOptions($draft) ?? [];
            foreach ($defs as $key => $def) {
                $out[$id][$key] = ['label' => $def['label'], 'value' => $values[$key] ?? $def['default'],
                    'allowed' => $def['choices'] === [] ? [true, false] : array_keys($def['choices'])];
            }
        }
        return $out;
    }

    /**
     * What changed between two versions of the file, in the words of the plugins' settings pages, for Review. Null when
     * it touches something no enabled plugin declares: then the file's own keys and values are shown.
     * @param \Closure(string, array<string, string>): string $say translates a text
     * @return ?list<array{name: string, old: ?string, new: ?string, diff: null}>
     */
    public static function changes(App $app, ?string $old, ?string $new, \Closure $say): ?array
    {
        [$a, $b] = array_map(static fn (?string $json): array => is_array($d = json_decode((string) $json, true)) ? $d : [], [$old, $new]);
        $plugins = Plugins::of($app);
        $out = [];
        foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $id) {
            [$pa, $pb] = [(array) ($a[$id] ?? []), (array) ($b[$id] ?? [])];
            $c = $plugins->context((string) $id);
            $defs = $c?->siteOptionDefs() ?? [];
            foreach (array_unique([...array_keys($pa), ...array_keys($pb)]) as $key) {
                if (($pa[$key] ?? null) !== ($pb[$key] ?? null) && !isset($defs[$key])) {
                    return null;
                }
            }
            if ($c === null) {
                continue;
            }
            $va = self::values($defs, $c->settings(), $pa);
            $vb = self::values($defs, $c->settings(), $pb);
            $text = static fn (array $def, bool|string $v): string => $say(is_bool($v) ? ($v ? 'On' : 'Off') : $def['choices'][$v], []);
            foreach ($defs as $key => $def) {
                if ($va[$key] !== $vb[$key]) {
                    $out[] = ['name' => $say($c->plugin->name, []) . ': ' . $say($def['label'], []),
                        'old' => $text($def, $va[$key]), 'new' => $text($def, $vb[$key]), 'diff' => null];
                }
            }
        }
        return $out;
    }
}
