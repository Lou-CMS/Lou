<?php

declare(strict_types=1);

namespace Lou\Setup;

use Lou\SiteConfig;

/**
 * The sites a new Lou site can start from: the folders in starters/ of a release that have a settings file (config.json, or config.php). Used by the
 * web installer and by Lou Desktop. In the repository the company site is site/ itself (Release copies it to
 * starters/example/).
 */
final class Starters
{
    /** What the starters that come with Lou are called where someone picks one. Any other folder goes by its site name. */
    private const KNOWN = [
        'example' => ['Company site', 'Home, about, services and contact pages, with a contact form and a newsletter sign-up. English and Hungarian.'],
        'blog'    => ['Blog', 'Text only: a home page with the latest posts, and an about page. English. Colours and typography can be picked later.'],
    ];

    /** @return array<string, array{name: string, summary: string, dir: string}> id => starter, the ones Lou knows first */
    public static function all(string $root): array
    {
        $dirs = [];
        foreach (glob("$root/starters/*", GLOB_ONLYDIR) ?: [] as $dir) {
            if (SiteConfig::nameIn($dir) !== null) {
                $dirs[basename($dir)] = $dir;
            }
        }
        if (!isset($dirs['example']) && is_dir("$root/tests") && SiteConfig::nameIn("$root/site") !== null) {
            $dirs['example'] = "$root/site";   // a checkout of the repository
        }
        $out = [];
        foreach (array_intersect_key(self::KNOWN, $dirs) + $dirs as $id => $_) {
            [$name, $summary] = self::KNOWN[$id] ?? [self::siteName($dirs[$id]) ?? (string) $id, ''];
            $out[$id] = ['name' => $name, 'summary' => $summary, 'dir' => $dirs[$id]];
        }
        return $out;
    }

    private static function siteName(string $dir): ?string
    {
        try {
            $c = SiteConfig::read($dir)->data;
        } catch (\Throwable) {
            return null;
        }
        return is_string($c['name'] ?? null) ? $c['name'] : null;
    }
}
