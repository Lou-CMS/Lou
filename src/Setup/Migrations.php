<?php

declare(strict_types=1);

namespace Lou\Setup;

use Lou\App;
use Lou\Content\History;
use Lou\Content\Workspace;
use Lou\LouException;
use Lou\SiteConfig;
use Lou\Support\Fs;

/**
 * Moves a site's files from an older format to the one this Lou writes (SiteConfig::FORMAT), one step per format.
 *
 * Nothing here runs by itself: the rebuild after an update, `php lou migrate`, a restored backup and an imported
 * site call it. A site in an older format keeps working until then, because Lou still reads it.
 *
 * Format 1 → 2: the settings move from site/config.php (PHP that returns an array) to site/config.json (data).
 */
final class Migrations
{
    /** Whether the site folder is in an older format than this Lou writes. Runs no file of the site. */
    public static function pending(string $siteDir): bool
    {
        return SiteConfig::nameIn($siteDir) !== null && SiteConfig::formatIn($siteDir) < SiteConfig::FORMAT;
    }

    /**
     * Brings one site folder to the newest format, in place. Safe to call again: a folder that is up to date is left
     * alone. Each step writes the new files before it removes the old ones, so a crash in between leaves a site that
     * still loads.
     *
     * Running it runs the site's config.php once (format 1), like loading the site does.
     *
     * @return array{added: list<string>, modified: list<string>, deleted: list<string>}|null what changed, relative
     *         to the folder; null when nothing had to
     * @throws LouException when the site can't be moved (it is left as it was), or is in a newer format than this Lou knows
     */
    public static function migrateDir(string $siteDir): ?array
    {
        if (!self::pending($siteDir)) {
            SiteConfig::nameIn($siteDir) === null || SiteConfig::read($siteDir);   // a newer format is refused here
            return null;
        }
        $changes = ['added' => [], 'modified' => [], 'deleted' => []];
        for ($format = SiteConfig::formatIn($siteDir); $format < SiteConfig::FORMAT; $format++) {
            $step = match ($format) {
                1 => self::settingsToJson($siteDir),
            };
            foreach ($step as $kind => $paths) {
                $changes[$kind] = array_values(array_unique([...$changes[$kind], ...$paths]));
            }
        }
        return $changes;
    }

    /**
     * Migrates the live site, and with it the changes waiting for review and everyone's draft, so that nobody's
     * changes turn into conflicts. History gets one entry for it, which can be undone like a publish.
     *
     * @return array{from: int, to: int, files: list<string>, history: ?string}|null null when the site is up to date
     */
    public static function run(App $app, string $by = 'Lou'): ?array
    {
        if (!self::pending($app->siteDir)) {
            return null;
        }
        $from = SiteConfig::formatIn($app->siteDir);
        // the new files are made in a copy first: History needs both versions, and a failure leaves the site alone
        $copy = $app->varDir . '/migrate-' . bin2hex(random_bytes(4));
        try {
            Fs::copyDir($app->siteDir, $copy, true);
            $changes = self::migrateDir($copy);
            if ($changes === null) {
                return null;
            }
            $summary = "Lou moved the site's files from format $from to format " . SiteConfig::FORMAT
                . ($from === 1 ? ' (the settings are in config.json now)' : '');
            $history = (new History($app))->record($changes, $copy, $by, [['by' => $by, 'summary' => $summary, 'at' => gmdate('c'), 'files' => []]]);
            foreach ([...$changes['added'], ...$changes['modified']] as $path) {
                Fs::copyFile("$copy/$path", $app->siteDir . "/$path", true);
            }
            foreach ($changes['deleted'] as $path) {
                @unlink($app->siteDir . "/$path");
            }
        } finally {
            Fs::removeDir($copy);
        }
        foreach ([Workspace::staging($app), ...Workspace::allDrafts($app)] as $workspace) {
            $workspace->migrate();
        }
        $files = [...$changes['added'], ...$changes['modified'], ...$changes['deleted']];
        sort($files);
        return ['from' => $from, 'to' => SiteConfig::FORMAT, 'files' => $files, 'history' => $history];
    }

    /**
     * Format 1 → 2. config.php is run once and what it returns is written as config.json. Form actions get their
     * name under "type" ({"type": "email", "to": […]}), which the form code has always read, instead of PHP's
     * unnamed first item, which JSON could only write as the key "0".
     *
     * @return array{added: list<string>, modified: list<string>, deleted: list<string>}
     */
    private static function settingsToJson(string $siteDir): array
    {
        $data = SiteConfig::read($siteDir)->data;
        $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;
        $json = json_encode($data, $flags);
        if ($json === false || json_decode($json, true) !== $data) {
            throw new LouException('site/config.php can\'t be turned into site/config.json: it returns something other than '
                . 'texts, numbers, true/false and lists of those' . (($at = self::notData($data)) !== null ? " (at $at)" : '')
                . '. The site keeps working with config.php; write config.json by hand to move it.');
        }
        foreach ((array) ($data['forms'] ?? []) as $id => $form) {
            foreach ((array) (is_array($form) ? ($form['actions'] ?? []) : []) as $i => $action) {
                if (is_array($action) && is_string($action[0] ?? null) && !isset($action['type'])) {
                    $name = $action[0];
                    unset($action[0]);
                    $data['forms'][$id]['actions'][$i] = ['type' => $name] + $action;
                }
            }
        }
        $existed = is_file("$siteDir/" . SiteConfig::FILE);
        Fs::write("$siteDir/" . SiteConfig::FILE, json_encode(['format' => 2] + $data, $flags) . "\n");
        unlink("$siteDir/" . SiteConfig::OLD_FILE);
        return ['added' => $existed ? [] : [SiteConfig::FILE], 'modified' => $existed ? [SiteConfig::FILE] : [], 'deleted' => [SiteConfig::OLD_FILE]];
    }

    /** Where in the settings the first value is that a data file can't hold, as "forms.contact.fields". */
    private static function notData(mixed $value, string $at = ''): ?string
    {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                if (($found = self::notData($v, ltrim("$at.$k", '.'))) !== null) {
                    return $found;
                }
            }
            return null;
        }
        $ok = $value === null || is_bool($value) || is_int($value) || (is_float($value) && is_finite($value))
            || (is_string($value) && mb_check_encoding($value, 'UTF-8'));
        return $ok ? null : ($at !== '' ? $at : 'the top');
    }
}
