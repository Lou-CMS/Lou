<?php

declare(strict_types=1);

namespace Lou\Build;

use Lou\App;
use Lou\LouException;
use Lou\Support\Fs;

/**
 * The live build as plain static files for any web host: a zip, or a folder (`php lou export`, Lou Desktop's
 * Export). Nothing in it needs PHP.
 *
 * - No PHP files anywhere (.php, .phtml, .phar).
 * - From the endpoint folder only what the public site uses: files the pages, styles and scripts point to (search.js,
 *   a plugin's script, the error page style…) and the search index. The admin's files, previews (p/) and the site icon
 *   copy for the admin's tabs stay out.
 * - .htaccess files only with $htaccess, for an Apache host: they carry the redirects, error pages and security
 *   headers there. Other hosts get the redirect pages (Builder writes one per old address) and 404.html.
 */
final class StaticExport
{
    public function __construct(private readonly App $app)
    {
    }

    /**
     * The files of the build in $buildDir to export, as relative paths with forward slashes.
     * @return list<string>
     */
    public function files(string $buildDir, bool $htaccess = false): array
    {
        $endpoint = trim((string) $this->app->config['endpoint_dir'], '/');
        $all = array_map(static fn (string $f): string => str_replace('\\', '/', $f), Fs::files($buildDir));
        $site = [];
        $inEndpoint = [];
        foreach ($all as $f) {
            if (self::isPhp($f) || (basename($f) === '.htaccess' && !$htaccess)) {
                continue;
            }
            if ($f === $endpoint || str_starts_with($f, "$endpoint/")) {
                $inEndpoint[substr($f, strlen($endpoint) + 1)] = true;
            } else {
                $site[] = $f;
            }
        }

        // the endpoint folder's files that the site points to, then what those point to in turn (a script's style)
        $keep = [];
        $queue = $site;
        while ($queue !== []) {
            $f = array_shift($queue);
            if (!preg_match('/\.(html?|css|js|mjs|json|xml|webmanifest|svg)$/i', $f)) {
                continue;
            }
            foreach ($this->references((string) @file_get_contents("$buildDir/$f"), $endpoint) as $ref) {
                if (isset($inEndpoint[$ref]) && !isset($keep[$ref]) && !self::adminOnly($ref)) {
                    $keep[$ref] = true;
                    $queue[] = "$endpoint/$ref";
                }
            }
        }
        // the search index: search.js loads its files by name, so nothing names them in the pages
        foreach (array_keys($inEndpoint) as $f) {
            if (str_starts_with($f, 'search/') && isset($keep['search.js'])) {
                $keep[$f] = true;
            }
        }
        $out = $site;
        foreach (array_keys($keep) as $f) {
            $out[] = "$endpoint/$f";
        }
        sort($out);
        return $out;
    }

    /**
     * Write the export: a .zip file, or a folder (which must be empty or not exist yet).
     * @return array{files: int, bytes: int}
     */
    public function write(string $buildDir, string $target, bool $htaccess = false): array
    {
        if (!is_file("$buildDir/index.html")) {
            throw new LouException("There is no build to export in $buildDir. Build the site first");
        }
        $files = $this->files($buildDir, $htaccess);
        if (str_ends_with(strtolower($target), '.zip')) {
            $tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
            $zip = new \ZipArchive();
            if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::EXCL) !== true) {
                throw new LouException("Cannot write $target");
            }
            foreach ($files as $f) {
                $zip->addFile("$buildDir/$f", $f);
                // pictures, fonts and video are compressed already
                if (preg_match('/\.(jpe?g|png|webp|avif|gif|woff2?|mp4|webm|pdf|zip)$/i', $f)) {
                    $zip->setCompressionName($f, \ZipArchive::CM_STORE);
                }
            }
            if (!$zip->close()) {
                @unlink($tmp);
                throw new LouException("Cannot finish writing $target. Is the disk full?");
            }
            if (!@rename($tmp, $target)) {
                @unlink($tmp);
                throw new LouException("Cannot write $target");
            }
            return ['files' => count($files), 'bytes' => (int) filesize($target)];
        }
        if (is_dir($target) && Fs::files($target) !== []) {
            throw new LouException("$target is not empty. Export into a new or empty folder");
        }
        $bytes = 0;
        foreach ($files as $f) {
            Fs::copyFile("$buildDir/$f", "$target/$f");
            $bytes += (int) filesize("$target/$f");
        }
        return ['files' => count($files), 'bytes' => $bytes];
    }

    /**
     * Paths inside the endpoint folder that a page, style or script names as /<endpoint>/<path>.
     * @return list<string>
     */
    private function references(string $text, string $endpoint): array
    {
        if ($text === '' || $endpoint === '') {
            return [];
        }
        preg_match_all('#/' . preg_quote($endpoint, '#') . '/([A-Za-z0-9._~\-/]+)#', $text, $m);
        return array_values(array_unique(array_map(static fn (string $p): string => rtrim($p, '/.'), $m[1])));
    }

    private static function isPhp(string $f): bool
    {
        return (bool) preg_match('/\.(php\d?|phtml|phar)$/i', $f);
    }

    /** Files of the admin and its tools: never on a static site, even if a page names one. */
    private static function adminOnly(string $f): bool
    {
        return str_starts_with($f, 'p/') || (bool) preg_match('#^(admin[\w-]*\.(js|css)|editor\.(js|css)|rich\.js|viewer\.js|site-icon\.\w+)$#', $f);
    }
}
