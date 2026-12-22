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

    /** @var array<string, string> output path (/assets/sizes/…) => cached file, used in this build */
    private array $files = [];
    /** @var array<string, array|null> picture file => copies(), worked out in this request */
    private array $known = [];

    /** @param bool $make whether missing copies are made (builds) or only cached ones are used */
    public function __construct(private readonly App $app, private readonly bool $make = false)
    {
    }

    /**
     * A picture under /assets/ and its copies, smallest first; null when it has none (an SVG or GIF, a picture outside
     * assets/, one no wider than the smallest width, or one GD can't read).
     * @return array{width: int, hash: string, copies: non-empty-list<array{path: string, width: int}>}|null
     *         width: the picture's own; hash: its content's (md5); path: /assets/sizes/<width>/…
     */
    public function copies(string $src): ?array
    {
        $file = self::file($this->app->siteDir, $src);   // a draft's site folder in previews
        if ($file === null) {
            return null;
        }
        if (array_key_exists($file, $this->known)) {
            return $this->known[$file];
        }
        $hash = md5_file($file) ?: '';
        $size = @getimagesize($file);
        $out = [];
        if ($size !== false && $hash !== '') {
            $dir = $this->app->varDir . '/cache/sizes';
            $rel = substr($file, strlen($this->app->siteDir . '/assets/'));
            foreach (self::WIDTHS as $w) {
                if ($w >= $size[0]) {
                    break;
                }
                $cached = $this->cached($dir, $file, $hash, $w);
                if ($cached !== null) {
                    $path = "/assets/sizes/$w/" . substr($rel, 0, -strlen(pathinfo($rel, PATHINFO_EXTENSION)))
                        . pathinfo($cached, PATHINFO_EXTENSION);
                    $this->files[$path] = $cached;
                    $out[] = ['path' => $path, 'width' => $w];
                }
            }
        }
        return $this->known[$file] = $out === [] ? null : ['width' => (int) $size[0], 'hash' => $hash, 'copies' => $out];
    }

    /**
     * The file of a picture address under /assets/ that may get copies: a JPEG, PNG or WebP in the site's assets
     * folder, not a copy itself, with no way out of it ("..", a scheme, odd characters). Null otherwise.
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     */
    public static function file(string $siteDir, string $src): ?string
    {
        $path = (string) parse_url($src, PHP_URL_PATH);
        if (!preg_match('#^/assets/(?!sizes/)[A-Za-z0-9._/-]+\.(?:jpe?g|png|webp)$#i', $path) || str_contains($path, '..')
            || str_contains($path, '//')) {
            return null;
        }
        return is_file($siteDir . $path) ? $siteDir . $path : null;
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
