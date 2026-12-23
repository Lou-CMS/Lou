<?php

declare(strict_types=1);

namespace Lou\Content;

use Lou\LouException;
use Lou\Support\Fs;

/**
 * Choices a theme offers for its look, such as a colour scheme or a typeface (Admin → Theme → Options).
 *
 * The theme declares them in templates/theme.json, so they come and go with the theme:
 *
 *   { "options": { "colours": { "label": {"en": "Colours"}, "help"?: "…", "choices": {
 *       "blue":  { "label": "Blue", "colours"?: ["#fff", "#2b4da6"] },
 *       "serif": { "label": "Serif", "font"?: "Charter, serif" } } } } }
 *
 * The first choice is the default. "colours" (swatches) and "font" (a sample) only help the person choosing: what a
 * choice does is up to the theme's CSS, which sees it through $v->option('colours') in the layout.
 *
 * What the site picked is in site/theme-options.json ({"colours": "green"}). It is the site's, not the theme's: a
 * choice the current theme doesn't know is ignored and kept, so switching back to a theme brings its look back.
 */
final class ThemeOptions
{
    public const DEFINITION = 'templates/theme.json';
    public const FILE = 'theme-options.json';
    private const ID = '/^[a-z][a-z0-9\-]{0,39}$/';

    /**
     * @param array<string, array{label: array<string, string>|string, help: array<string, string>|string,
     *        choices: array<string, array{label: array<string, string>|string, colours: list<string>, font: string}>}> $options
     * @param array<string, string> $saved
     */
    private function __construct(public readonly array $options, public readonly array $saved)
    {
    }

    public static function load(string $siteDir): self
    {
        $def = is_file("$siteDir/" . self::DEFINITION) ? self::parse(Fs::readJson("$siteDir/" . self::DEFINITION)) : [];
        $saved = is_file("$siteDir/" . self::FILE) ? Fs::readJson("$siteDir/" . self::FILE) : [];
        return new self($def, array_filter($saved, 'is_string'));
    }

    /** @return array<string, string> option => choice: the site's where the theme has it, else the default */
    public function chosen(): array
    {
        $out = [];
        foreach ($this->options as $id => $o) {
            $saved = $this->saved[$id] ?? '';
            $out[$id] = isset($o['choices'][$saved]) ? $saved : (string) array_key_first($o['choices']);
        }
        return $out;
    }

    /**
     * What theme-options.json holds after choosing: only choices that differ from the theme's defaults, plus those of
     * other themes. Unknown options and choices are refused.
     * @param array<string, mixed> $input option => choice
     * @return array<string, string>
     */
    public function choose(array $input): array
    {
        $out = $this->saved;
        foreach ($input as $id => $choice) {
            if (!is_string($choice) || !isset($this->options[$id]['choices'][$choice])) {
                throw new LouException('The theme has no such option');
            }
            unset($out[$id]);
            if ($choice !== (string) array_key_first($this->options[$id]['choices'])) {
                $out[$id] = $choice;
            }
        }
        ksort($out);
        return $out;
    }

    /** Problems with a theme-options.json or theme.json written by hand or by an assistant (empty = OK). @return list<string> */
    public static function check(string $path, string $content): array
    {
        $data = json_decode($content, true);
        if (!is_array($data)) {
            return ["$path: invalid JSON (an object is expected)"];
        }
        if ($path === self::FILE) {
            foreach ($data as $id => $choice) {
                if (!is_string($choice) || !preg_match(self::ID, (string) $id)) {
                    return ["$path holds option => choice, both short texts, e.g. {\"colours\": \"green\"}"];
                }
            }
            return [];
        }
        try {
            self::parse($data);
        } catch (LouException $e) {
            return [$e->getMessage()];
        }
        return [];
    }

    /** @param array<mixed> $d @return array<string, array<string, mixed>> */
    private static function parse(array $d): array
    {
        $file = self::DEFINITION;
        if (!is_array($d['options'] ?? null)) {
            throw new LouException("$file: \"options\" must be an object of option => {label, choices}");
        }
        $out = [];
        foreach ($d['options'] as $id => $o) {
            $choices = is_array($o) ? ($o['choices'] ?? null) : null;
            if (!preg_match(self::ID, (string) $id) || !is_array($choices) || $choices === [] || array_is_list($choices)) {
                throw new LouException("$file: option '$id' needs \"choices\", an object of choice => {label} (ids: lowercase letters, digits and dashes)");
            }
            $list = [];
            foreach ($choices as $cid => $c) {
                $colours = is_array($c) ? ($c['colours'] ?? []) : null;
                if (!preg_match(self::ID, (string) $cid) || !is_array($colours)) {
                    throw new LouException("$file: choice '$cid' of '$id' must be an object with a label (ids: lowercase letters, digits and dashes)");
                }
                foreach ($colours as $hex) {
                    if (!is_string($hex) || !preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $hex)) {
                        throw new LouException("$file: \"colours\" of '$cid' is a list of colours like #2b4da6");
                    }
                }
                $font = $c['font'] ?? '';
                if (!is_string($font)) {
                    throw new LouException("$file: \"font\" of '$cid' is a font stack, e.g. \"Charter, serif\"");
                }
                $list[$cid] = ['label' => Collection::labels($c['label'] ?? (string) $cid, $file), 'colours' => array_values($colours), 'font' => $font];
            }
            $out[$id] = ['label' => Collection::labels($o['label'] ?? (string) $id, $file), 'help' => Collection::labels($o['help'] ?? '', $file), 'choices' => $list];
        }
        return $out;
    }
}
