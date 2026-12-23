<?php

declare(strict_types=1);

namespace Lou\Backup;

use Lou\Env;
use Lou\LouException;

/**
 * How big a backup may get when it is unpacked, so a zip bomb is refused before it fills the disk.
 *
 * What makes a real backup large is media, which hardly compresses. So up to $unpackedMb anything passes, and past
 * that the unpacked files may be $ratio times the zip's own size.
 *
 * Only .env.php can change the limits ('restore_limits'): that needs FTP/SSH access, so neither a stolen admin login
 * nor an assistant can lift them.
 */
final class RestoreLimits
{
    private const KEYS = ['unpacked_mb', 'ratio', 'files'];

    public function __construct(
        public readonly int $unpackedMb = 512,
        public readonly int $ratio = 20,
        public readonly int $files = 100000,
    ) {
    }

    /** The limits in this .env.php; what it doesn't set keeps its default. */
    public static function load(string $envFile): self
    {
        $set = Env::readFile($envFile)['restore_limits'] ?? [];
        $known = is_array($set) ? array_intersect_key($set, array_flip(self::KEYS)) : [];
        if ($known !== $set || array_filter($known, static fn (mixed $v): bool => !is_int($v) || $v < 1)) {
            throw new LouException('restore_limits in .env.php must be an array of unpacked_mb, ratio and files, each a whole number from 1');
        }
        $default = new self();
        return new self($known['unpacked_mb'] ?? $default->unpackedMb, $known['ratio'] ?? $default->ratio, $known['files'] ?? $default->files);
    }

    /**
     * Throws when the zip would unpack to more than the limits allow. Reads only the zip's index.
     * @param array<string, mixed> $files the manifest's files (only these are unpacked)
     */
    public function check(\ZipArchive $zip, array $files, int $zipSize): void
    {
        if (count($files) > $this->files) {
            throw new LouException('The backup has too many files: more than {n}. If you trust it, raise files under restore_limits in .env.php.', [], ['n' => $this->files]);
        }
        $limit = max($this->unpackedMb * 1024 * 1024, $zipSize * $this->ratio);
        $total = 0;
        foreach (array_keys($files) as $name) {
            $total += (int) ($zip->statName((string) $name)['size'] ?? 0);
            if ($total > $limit) {
                throw new LouException('The backup is too large when unpacked: more than {mb} MB and more than {ratio} times the size of the zip. If you trust it, raise unpacked_mb or ratio under restore_limits in .env.php.', [], ['mb' => $this->unpackedMb, 'ratio' => $this->ratio]);
            }
        }
    }
}
