<?php

declare(strict_types=1);

namespace Lou;

/**
 * Where a site keeps its settings, and which format its files are in.
 *
 * site/config.json is a data file: {"format": 2, "name": "…", "languages": ["en"], …}. Sites made before it have
 * site/config.php, a PHP file that returns the same settings as an array. Lou still reads that one when there is no
 * config.json, so a site keeps working until its update turns the file into config.json.
 *
 * The format number says how the files under site/ are laid out. A site with config.php is format 1. Lou refuses a
 * site whose format is newer than FORMAT, because it can't know what changed.
 */
final class SiteConfig
{
    public const FILE = 'config.json';
    /** The settings file of format 1. */
    public const OLD_FILE = 'config.php';
    /** Both names, the one that counts first. */
    public const NAMES = [self::FILE, self::OLD_FILE];
    /** The newest site format this Lou reads, and the one it writes. */
    public const FORMAT = 2;
    /** The format of a site that has no config.json. */
    public const FIRST_FORMAT = 1;

    /** @param array<string, mixed> $data the settings, without "format" */
    private function __construct(
        /** FILE, OLD_FILE, or null when the site has neither */
        public readonly ?string $file,
        public readonly array $data,
        public readonly int $format,
        /** @var list<string> build warnings about the file itself */
        public readonly array $notes,
    ) {
    }

    public static function isName(string $path): bool
    {
        return in_array($path, self::NAMES, true);
    }

    /** Whether taking this file away would leave the site folder without its settings. */
    public static function isOnlyOne(string $siteDir, string $path): bool
    {
        return self::isName($path) && array_filter(self::NAMES, static fn (string $n): bool => $n !== $path && is_file("$siteDir/$n")) === [];
    }

    /** The settings file of a site folder: config.json when there is one, else config.php, else null. */
    public static function nameIn(string $siteDir): ?string
    {
        foreach (self::NAMES as $name) {
            if (is_file("$siteDir/$name")) {
                return $name;
            }
        }
        return null;
    }

    /**
     * The format a site folder is in, without running any file of it: FIRST_FORMAT with config.php (or no settings
     * file), else what config.json says, also when that is newer than this Lou reads.
     */
    public static function formatIn(string $siteDir): int
    {
        if (self::nameIn($siteDir) !== self::FILE) {
            return self::FIRST_FORMAT;
        }
        $data = json_decode((string) file_get_contents("$siteDir/" . self::FILE), true);
        $format = is_array($data) ? ($data['format'] ?? self::FORMAT) : self::FORMAT;
        return is_int($format) && $format > self::FIRST_FORMAT ? $format : self::FORMAT;
    }

    /** @throws LouException when the file can't be read as settings, or is in a format newer than this Lou knows */
    public static function read(string $siteDir): self
    {
        $name = self::nameIn($siteDir);
        if ($name === null) {
            return new self(null, [], self::FIRST_FORMAT, []);
        }
        if ($name === self::OLD_FILE) {
            $data = self::load("$siteDir/$name");
            if (!is_array($data)) {
                throw new LouException('site/config.php must return an array');
            }
            return new self($name, $data, self::FIRST_FORMAT, []);
        }
        $data = self::decode((string) file_get_contents("$siteDir/$name"));
        $format = $data['format'] ?? self::FORMAT;
        unset($data['format']);
        $notes = is_file("$siteDir/" . self::OLD_FILE)
            ? ['config.php is ignored, the settings are in config.json (delete config.php)'] : [];
        return new self($name, $data, $format, $notes);
    }

    /**
     * What is wrong with the text of a config.json (empty = fine). Also used for one an assistant or an upload brings.
     * @return list<string>
     */
    public static function check(string $json): array
    {
        try {
            self::decode($json);
        } catch (LouException $e) {
            return [str_replace('site/config.json', 'config.json', $e->getMessage())];
        }
        return [];
    }

    /** @return array<string, mixed> */
    private static function decode(string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new LouException('site/config.json must hold the settings as an object, like {"format": ' . self::FORMAT . ', "name": "…"}'
                . ($data === null ? ' (' . json_last_error_msg() . ')' : ''));
        }
        $format = $data['format'] ?? self::FORMAT;
        if (!is_int($format) || $format <= self::FIRST_FORMAT) {
            throw new LouException('site/config.json: "format" must be a whole number, ' . self::FORMAT . ' in this version of Lou');
        }
        if ($format > self::FORMAT) {
            throw new LouException("site/config.json: this site is in format $format, and this version of Lou reads up to format "
                . self::FORMAT . '. Update Lou to open it.');
        }
        return $data;
    }

    /** Runs site/config.php on its own: it sees none of the variables of the code that loads it, and no $this. */
    private static function load(string $__file): mixed
    {
        return require $__file;
    }
}
