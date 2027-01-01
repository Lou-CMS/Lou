<?php

declare(strict_types=1);

namespace Lou\Setup;

use Lou\App;
use Lou\LouException;
use Lou\Plugin\Manifest;
use Lou\Plugin\Plugins;
use Lou\Plugin\Store;
use Lou\Support\Fs;

/**
 * The Lou that ran before the last update, kept in var/previous/, so going back needs no download: Admin → Updates →
 * Go back, or `php lou update --back`. When the new version doesn't even start, its own command still does:
 * `php var/previous/lou update --back --root=.`
 *
 *   var/previous/src, stubs, lou, …     Deployer::CODE
 *   var/previous/installed-plugins/<id> the official plugins as they were
 *   var/previous/previous.json          version, for (the version that replaced it), at, files (path => sha256)
 *
 * Only code goes back: site/, settings, the database and uploads stay as they are now. A plugin goes back only when its
 * newer version doesn't run on the older Lou. The copy is offered while the version that replaced it is the one
 * installed, so not after an update by FTP or Git.
 */
final class PreviousVersion
{
    private const PLUGINS = 'installed-plugins';

    public function __construct(private readonly App $app)
    {
    }

    public function dir(): string
    {
        return $this->app->varDir . '/previous';
    }

    /** The version of the code in the install folder. Not App::VERSION: the kept copy's own command runs this too. */
    public function installed(): string
    {
        $file = $this->app->root . '/src/App.php';
        $code = is_file($file) ? (string) file_get_contents($file) : '';
        return preg_match("/const VERSION = '([^']+)'/", $code, $m) ? $m[1] : '';
    }

    /** @return array{version: string, for: string, at: string, files: array<string, string>}|null null: nothing to go back to */
    public function info(): ?array
    {
        $file = $this->dir() . '/previous.json';
        $info = is_file($file) ? Fs::readJson($file) : [];
        if (!is_string($info['version'] ?? null) || !is_string($info['for'] ?? null) || !is_array($info['files'] ?? null)
            || $info['for'] !== $this->installed()) {
            return null;
        }
        return ['version' => $info['version'], 'for' => $info['for'], 'at' => (string) ($info['at'] ?? ''), 'files' => $info['files']];
    }

    /**
     * Keeps the installed code, right before $to replaces it. Installing the same version again keeps the older copy:
     * that is still the one to go back to.
     */
    public function keep(string $to): void
    {
        $version = $this->installed();
        if ($version === '' || $version === $to) {
            return;
        }
        foreach (glob($this->app->varDir . '/.previous-*', GLOB_ONLYDIR) ?: [] as $cut) {   // a copy that was cut off
            Fs::removeDir($cut);
        }
        $stage = $this->app->varDir . '/.previous-' . bin2hex(random_bytes(4));
        try {
            foreach (Deployer::CODE as $item) {
                $from = $this->app->root . "/$item";
                if (is_dir($from)) {
                    Fs::copyDir($from, "$stage/$item");
                } elseif (is_file($from)) {
                    Fs::copyFile($from, "$stage/$item");
                }
            }
            foreach ($this->plugins($this->app->root . '/plugins') as $id => $m) {
                Fs::copyDir($m->dir, "$stage/" . self::PLUGINS . "/$id");
            }
            $files = [];
            foreach (Fs::files($stage) as $rel) {
                $files[$rel] = (string) hash_file('sha256', "$stage/$rel");
            }
            Fs::writeJson("$stage/previous.json", ['version' => $version, 'for' => $to, 'at' => gmdate('c'), 'files' => $files]);
            Fs::removeDir($this->dir());
            if (!rename($stage, $this->dir())) {
                throw new LouException("Cannot move $stage to " . $this->dir());
            }
        } finally {
            Fs::removeDir($stage);
        }
    }

    /**
     * Puts the kept code back.
     * @return array{from: string, to: string, plugins: list<string>} plugins: the ones that went back too
     */
    public function restore(): array
    {
        $info = $this->info() ?? throw new LouException('There is no previous version to go back to.');
        $files = Fs::files($this->dir());
        $expected = [...array_keys($info['files']), 'previous.json'];
        sort($files);
        sort($expected);
        $whole = $files === $expected;
        foreach ($info['files'] as $rel => $hash) {
            $whole = $whole && hash_equals((string) $hash, (string) hash_file('sha256', $this->dir() . "/$rel"));
        }
        if (!$whole) {
            throw new LouException('The kept copy of Lou {version} was changed or is not complete, so it was not used. Upload the release zip of that version instead.', [], ['version' => $info['version']]);
        }
        $now = $this->plugins($this->app->root . '/plugins');
        $back = [];
        foreach ($this->plugins($this->dir() . '/' . self::PLUGINS) as $id => $m) {
            if (isset($now[$id]) && !$now[$id]->fitsLou($info['version']) && $m->fitsLou($info['version'])) {
                $back[] = $id;
            }
        }
        // after the swap an autoload would read the other version's file, so what is still needed is loaded before it
        class_exists(Store::class);
        class_exists(Plugins::class);
        (new Deployer($this->dir()))->deploy($this->app->root);
        foreach ($back as $id) {
            Store::swapIn($this->app, $this->dir() . '/' . self::PLUGINS . "/$id", $id, true);
        }
        Plugins::forget($this->app);
        return ['from' => $info['for'], 'to' => $info['version'], 'plugins' => $back];
    }

    /** @return array<string, Manifest> the plugins in a folder; one that can't be read is left out */
    private function plugins(string $dir): array
    {
        $out = [];
        foreach (glob("$dir/*/plugin.json") ?: [] as $json) {
            try {
                $out[basename(dirname($json))] = Manifest::fromDir(dirname($json), true);
            } catch (\Throwable) {
            }
        }
        return $out;
    }
}
