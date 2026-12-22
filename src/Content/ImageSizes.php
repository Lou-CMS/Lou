<?php

declare(strict_types=1);

namespace Lou\Content;

use Lou\Admin\ImageProcessor;
use Lou\App;
use Lou\Support\Fs;

/**
 * Smaller copies of the site's pictures, for srcset: $v->image() offers the browser 480, 960 and 1440 px wide copies
 * next to the picture itself, and the browser downloads the one that fits the screen.
 *
 * The copies are made at build time from any JPEG, PNG or WebP under site/assets/ (uploads and the design's own
 * pictures), only in widths smaller than the picture, and kept in var/cache/sizes/ by the picture's content, so each is
 * made once. A build writes the ones its pages use to /assets/sizes/<width>/<the picture's path under assets/>.
 * Outside a build (the editor, admin pages) nothing is made: only copies already in the cache are offered.
 */
final class ImageSizes
{
    /** The widths offered (px). Only those smaller than the picture are made; the picture itself is the largest. */
    public const WIDTHS = [480, 960, 1440];
    private const TYPES = ['jpg', 'jpeg', 'png', 'webp'];

    /** @var array<string, string> output path (/assets/sizes/…) => cached file, used in this build */
    private array $files = [];
    /** @var array<string, list<array{path: string, width: int}>> picture path => its copies, worked out in this request */
    private array $known = [];

    /** @param bool $make whether missing copies are made (builds) or only cached ones are used */
    public function __construct(private readonly App $app, private readonly bool $make = false)
    {
    }

    /**
     * The copies of a picture under /assets/, smallest first, without the picture itself; [] when it has none (an SVG
     * or GIF, a picture outside assets/, one no wider than the smallest width, or one GD can't read).
     * @param string $hash the picture's content hash (md5)
     * @return list<array{path: string, width: int}> path: /assets/sizes/<width>/…
     */
    public function copies(string $src, string $hash): array
    {
        $src = (string) parse_url($src, PHP_URL_PATH);
        if (!str_starts_with($src, '/assets/') || str_contains($src, '..') || str_starts_with($src, '/assets/sizes/')
            || !in_array(strtolower(pathinfo($src, PATHINFO_EXTENSION)), self::TYPES, true)) {
            return [];
        }
        $key = "$src|$hash";
        if (isset($this->known[$key])) {
            return $this->known[$key];
        }
        $file = $this->app->siteDir . $src;   // a draft's site folder in previews
        $size = is_file($file) ? @getimagesize($file) : false;
        $out = [];
        if ($size !== false && $hash !== '') {
            $dir = $this->app->varDir . '/cache/sizes';
            foreach (self::WIDTHS as $w) {
                if ($w >= $size[0]) {
                    break;
                }
                $cached = $this->cached($dir, $file, $hash, $w);
                if ($cached === null) {
                    continue;
                }
                $path = '/assets/sizes/' . $w . '/' . substr($src, strlen('/assets/'), -strlen(pathinfo($src, PATHINFO_EXTENSION)))
                    . pathinfo($cached, PATHINFO_EXTENSION);
                $this->files[$path] = $cached;
                $out[] = ['path' => $path, 'width' => $w];
            }
        }
        return $this->known[$key] = $out;
    }

    /** The cached copy of $file at width $w, made now when the build may; null when there is none. */
    private function cached(string $dir, string $file, string $hash, int $w): ?string
    {
        $name = "$hash-$w";
        foreach (['webp', 'png', 'jpg'] as $ext) {
            if (is_file("$dir/$name.$ext")) {
                return "$dir/$name.$ext";
            }
        }
        if (!$this->make) {
            return null;
        }
        try {
            $made = (new ImageProcessor($w))->processTo($file, "$dir/$name");
        } catch (\Throwable) {
            return null;   // the picture itself is still shown
        }
        return "$dir/" . $made['file'];
    }

    /** Copies the copies this build used into <out>/assets/sizes/. */
    public function write(string $outDir): void
    {
        foreach ($this->files as $path => $file) {
            if (is_file($file)) {
                Fs::copyFile($file, $outDir . $path, true);
            }
        }
    }

    /** @return array<string, mixed> what the next part of a chunked build needs */
    public function exportState(): array
    {
        return ['files' => $this->files];
    }

    /** @param array<string, mixed> $state from exportState() */
    public function importState(array $state): void
    {
        $this->files = $state['files'] ?? [];
    }
}
