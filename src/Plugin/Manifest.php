<?php

declare(strict_types=1);

namespace Lou\Plugin;

use Lou\App;
use Lou\LouException;
use Lou\Support\Fs;

/**
 * A plugin's plugin.json, read without running any of its code, so the admin can describe a plugin that is off.
 *
 *   {
 *     "id": "forms", "name": "Forms", "version": "1.0.0", "lou": ">=0.19", "api": 1, "requires": [],
 *     "summary": "Contact and quote forms: email, a submissions inbox, spam protection.",
 *     "exposes": {"public_endpoints": ["submit"], "stores_visitor_data": true, "outside_services": ["SMTP server"]}
 *   }
 *
 * "lou" is the oldest Lou the plugin runs on (a range like ">=0.19", see Constraint). "api" is the plugin interface it
 * was written for (self::API). Together they say whether a plugin fits: a new Lou version keeps every plugin whose
 * interface it still offers, so a plugin needs no upper limit on the Lou version. A plugin.json without "api" is from
 * before the number and is judged by its range alone.
 *
 * Official plugins live in plugins/<id>/ (namespace Lou\Plugin\<Name>\), local ones in local-plugins/<id>/ (namespace
 * LouLocal\<Name>\). Either way the folder holds plugin.json, Plugin.php (the class that registers what it adds) and src/.
 */
final class Manifest
{
    public const ID = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';
    public const VERSION = '/^\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?$/';

    /**
     * The plugin interface this Lou offers: what a plugin's class is given and may register (Registry, Context, the
     * hooks). It goes up by one when a change breaks plugins written for the number before, and only then.
     */
    public const API = 1;

    /**
     * @param list<string> $requires
     * @param array<string, mixed> $exposes
     */
    private function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $version,
        public readonly string $lou,
        public readonly ?int $api,
        public readonly array $requires,
        public readonly string $summary,
        public readonly array $exposes,
        public readonly string $dir,
        public readonly bool $official,
    ) {
    }

    public static function fromDir(string $dir, bool $official): self
    {
        $dir = rtrim($dir, '/');
        if (!is_file("$dir/plugin.json")) {
            throw new LouException('No plugin.json in ' . basename($dir));
        }
        $m = self::check(Fs::readJson("$dir/plugin.json"));
        if ($m['id'] !== basename($dir)) {
            throw new LouException("Plugin folder " . basename($dir) . " holds plugin '{$m['id']}': the folder must be named after its id");
        }
        if (!is_file("$dir/Plugin.php")) {
            throw new LouException("Plugin '{$m['id']}' has no Plugin.php");
        }
        return new self($m['id'], $m['name'], $m['version'], $m['lou'], $m['api'], $m['requires'], $m['summary'], $m['exposes'], $dir, $official);
    }

    /**
     * Validates a decoded plugin.json and returns it normalized.
     * @return array{id: string, name: string, version: string, lou: string, api: ?int, requires: list<string>, summary: string, exposes: array<string, mixed>}
     */
    public static function check(mixed $m): array
    {
        if (!is_array($m)) {
            throw new LouException('plugin.json must hold an object');
        }
        $id = (string) ($m['id'] ?? '');
        if (strlen($id) < 2 || strlen($id) > 40 || !preg_match(self::ID, $id)) {
            throw new LouException("Plugin id '$id' must be 2-40 lowercase letters, digits and single hyphens, starting with a letter");
        }
        $version = (string) ($m['version'] ?? '');
        if (!preg_match(self::VERSION, $version)) {
            throw new LouException("Plugin '$id' has no valid version (like 1.2.3)");
        }
        $lou = trim((string) ($m['lou'] ?? ''));
        Constraint::parse($lou);   // throws on nonsense
        $api = $m['api'] ?? null;
        if ($api !== null && (!is_int($api) || $api < 1)) {
            throw new LouException("Plugin '$id': \"api\" is the number of the plugin interface it was written for, such as " . self::API);
        }
        $requires = array_values(array_map('strval', (array) ($m['requires'] ?? [])));
        foreach ($requires as $r) {
            if (!preg_match(self::ID, $r) || $r === $id) {
                throw new LouException("Plugin '$id' requires '$r', which is not a plugin id");
            }
        }
        $exposes = (array) ($m['exposes'] ?? []);
        return [
            'id'       => $id,
            'name'     => trim((string) ($m['name'] ?? $id)) ?: $id,
            'version'  => $version,
            'lou'      => $lou,
            'api'      => $api,
            'requires' => $requires,
            'summary'  => trim((string) ($m['summary'] ?? '')),
            'exposes'  => [
                'public_endpoints'    => array_values(array_map('strval', (array) ($exposes['public_endpoints'] ?? []))),
                'stores_visitor_data' => (bool) ($exposes['stores_visitor_data'] ?? false),
                'outside_services'    => array_values(array_map('strval', (array) ($exposes['outside_services'] ?? []))),
            ],
        ];
    }

    /**
     * Whether a copy of the plugin comes with every Lou (starters/plugins/) and the installer offers it. A bigger one
     * opts out with "seed": false in plugin.json: it is downloaded when an admin installs it on Settings → Plugins.
     */
    public static function comesWithLou(string $dir): bool
    {
        return is_file("$dir/plugin.json") && (Fs::readJson("$dir/plugin.json")['seed'] ?? true) !== false;
    }

    /** "form-uploads" → "FormUploads". */
    public static function studly(string $id): string
    {
        return str_replace(' ', '', ucwords(str_replace('-', ' ', $id)));
    }

    /** The PHP namespace the plugin's classes live in (no trailing backslash). */
    public function namespace(): string
    {
        return ($this->official ? 'Lou\\Plugin\\' : 'LouLocal\\') . self::studly($this->id);
    }

    public function className(): string
    {
        return $this->namespace() . '\\Plugin';
    }

    /** Whether this plugin says it works with that Lou version (its range only: another version's interface isn't known here). */
    public function fitsLou(string $louVersion): bool
    {
        return Constraint::matches($this->lou, $louVersion);
    }

    /** Why this plugin can't run on the Lou that is installed, or null when it fits. */
    public function misfit(): ?string
    {
        if (!$this->fitsLou(App::VERSION)) {
            return "$this->name $this->version needs Lou $this->lou (this is " . App::VERSION . ')';
        }
        if ($this->api !== null && $this->api !== self::API) {
            return "$this->name $this->version was written for plugin interface $this->api, and this Lou offers " . self::API
                . ($this->api > self::API ? ' (update Lou)' : ' (update the plugin)');
        }
        return null;
    }

    /** Whether a plugin version listed for download fits: its "lou" range and, when it names one, its interface. */
    public static function listedFits(mixed $lou, mixed $api, string $louVersion = App::VERSION): bool
    {
        return Constraint::matches(is_string($lou) ? $lou : '', $louVersion) && ($api === null || $api === self::API);
    }

    /** @return array<string, mixed> for JSON (the admin, the CLI, describe_site) */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'version' => $this->version, 'lou' => $this->lou, 'api' => $this->api,
            'requires' => $this->requires, 'summary' => $this->summary, 'exposes' => $this->exposes, 'official' => $this->official];
    }
}
