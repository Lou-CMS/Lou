<?php

declare(strict_types=1);

namespace Lou\Setup;

/**
 * The sites a new Lou site can start from: the folders in starters/ of a release that have a config.php. Used by the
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
        foreach (glob("$root/starters/*/config.php") ?: [] as $config) {
            $dirs[basename(dirname($config))] = dirname($config);
        }
        if (!isset($dirs['example']) && is_dir("$root/tests") && is_file("$root/site/config.php")) {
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
            $c = (static fn (string $f) => require $f)("$dir/config.php");
        } catch (\Throwable) {
            return null;
        }
        return is_array($c) && is_string($c['name'] ?? null) ? $c['name'] : null;
    }
}
