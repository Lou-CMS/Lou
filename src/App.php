<?php

declare(strict_types=1);

namespace Lou;

use Lou\Support\Keys;

/**
 * Holds the install paths and the merged site configuration.
 */
final class App
{
    public const VERSION = '0.18.0';
    /** The Git commit a release zip was built from ('' in a checkout). Release::build() fills it in. */
    public const COMMIT = '';
    /** For a main build made from a released commit: that release's version, e.g. '0.5.0' (else ''). */
    public const SAME_AS_RELEASE = '';

    private const DEFAULTS = [
        'name'             => 'Lou site',
        'base_url'         => '',          // e.g. https://example.com (needed for sitemap + hreflang)
        'languages'        => ['en'],
        'default_language' => 'en',
        'prefix_default'   => false,       // false: default language at /, others at /<lang>/
        'output_dir'       => 'public',    // relative to the install root, or absolute
        'output_swap'      => 'rename',    // 'contents' for a document root Lou can't rename (see Build\Output)
        'keep_builds'      => 5,
        'endpoint_dir'     => '_lou',      // web folder of the admin, form and MCP endpoints (installs since 0.2 use a neutral name)
    ];

    /**
     * Every key site/config.json may hold, besides those of DEFAULTS and SETTINGS. Lou reads no other key, so the build
     * reports any other as a warning (a typo such as 'langauges' would otherwise go unnoticed).
     */
    public const SITE_KEYS = ['seo', 'forms', 'captcha', 'rate_limit', 'allowed_origins', 'admin', 'history', 'git', 'search',
        'bridge', 'updates'];

    /**
     * The keys inside those settings, where Lou knows them all (see Keys::unknownInside() for how to read the map). A
     * form's fields, actions and destination are left to the plugins that read them.
     */
    public const SITE_KEYS_INSIDE = [
        'seo'        => ['title_pattern', 'social_tags', 'structured_data', 'share_image', 'logo', 'same_as'],
        'mail'       => ['transport', 'from', 'from_name'],
        'captcha'    => ['turnstile' => ['site_key'], 'recaptcha' => ['site_key', 'min_score']],
        'rate_limit' => ['max', 'window'],
        'admin'      => ['image_max_width', 'repeatable'],
        'history'    => ['keep', 'days'],
        'git'        => ['commit'],
        'search'     => ['shard_over_kb'],
        'bridge'     => ['allowed_origins'],
        'updates'    => ['repo'],
        'forms'      => ['*' => ['fields', 'actions', 'destination', 'success' => ['page'], 'success_message', 'captcha',
            'rate_limit' => ['max', 'window'], 'require_token', 'min_seconds', 'keep_files_days']],
    ];

    /** Folder name new installs get for the endpoints, so the public site does not say which CMS it runs. */
    public const NEUTRAL_ENDPOINT_DIR = '_app';

    public readonly string $root;
    public readonly string $siteDir;
    public readonly string $varDir;
    public readonly string $stubsDir;
    /** @var array<string, mixed> */
    public readonly array $config;
    /** @var list<string> what the build says about the site's settings file and its keys (Site::warnings()) */
    public readonly array $configNotes;
    /** The site's settings file: SiteConfig::FILE, SiteConfig::OLD_FILE, or null when it has none. */
    public readonly ?string $configFile;
    /** The format the site's files are in (SiteConfig::FORMAT is the newest this Lou knows). */
    public readonly int $format;

    public function __construct(string $root, ?string $siteDir = null)
    {
        $this->root = rtrim($root, '/');
        $this->siteDir = rtrim($siteDir ?? $this->root . '/site', '/');
        $this->varDir = $this->root . '/var';
        $this->stubsDir = dirname(__DIR__) . '/stubs';

        $file = SiteConfig::read($this->siteDir);
        $site = $file->data;
        $name = $file->file ?? SiteConfig::FILE;
        $notes = $file->notes;
        $unknown = [...Keys::unknown($site, [...array_keys(self::DEFAULTS), ...self::SETTINGS, ...self::SITE_KEYS]),
            ...Keys::unknownInside($site, self::SITE_KEYS_INSIDE)];
        if ($unknown !== []) {
            $notes[] = "$name: unknown key " . implode(', ', $unknown) . ' (Lou reads no setting by that name; a key of your own starts with "x-")';
        }
        if ($elsewhere = array_intersect(self::serverOnly(), array_map('strval', array_keys($site)))) {
            $notes[] = "$name: " . implode(', ', $elsewhere) . ' is ignored here (it is a setting of this server, changed in the admin)';
        }
        $this->configNotes = $notes;
        $this->configFile = $file->file;
        $this->format = $file->format;
        // server settings only (App::SETTINGS minus SITE_ALLOWED): site content, or an assistant's draft, can't move the
        // admin, turn off 2FA, the CSP or login protection, open the assistant bridge or redirect problem reports
        foreach (self::serverOnly() as $key) {
            unset($site[$key]);
        }
        $settings = $this->settings();
        $config = array_replace(self::DEFAULTS, $site, $settings);
        if (isset($settings['mail'])) {
            // the admin only sets some mail keys; keep the rest from site/config.json
            $config['mail'] = array_replace((array) ($site['mail'] ?? []), (array) $settings['mail']);
        }
        if (!self::validEndpointDir((string) $config['endpoint_dir'])) {
            throw new LouException("endpoint_dir '{$config['endpoint_dir']}' must be 2-40 lowercase letters, digits, _ or -, and not start with . or -");
        }
        if (!in_array($config['default_language'], $config['languages'], true)) {
            throw new LouException("default_language '{$config['default_language']}' is not in languages");
        }
        $this->config = $config;
    }

    /** The site's settings file as messages name it: site/config.json, or site/config.php on a site that still has that. */
    public function settingsFile(): string
    {
        return 'site/' . ($this->configFile ?? SiteConfig::FILE);
    }

    /**
     * Install settings (var/settings.json), changed in the admin or written by the installer.
     * They belong to this server, not to the site, so they override site/config.json.
     */
    public const SETTINGS = ['base_url', 'mail', 'output_dir', 'output_swap', 'admin_language', 'endpoint_dir', 'admin_slug', 'require_2fa', 'csp', 'permissions', 'indexnow', 'protection', 'admin_host', 'cloudflare_access', 'mcp', 'admin_bar', 'problems', 'update_email'];

    /**
     * The settings site/config.json may also hold (Git and CLI installs set them there). Every other key of SETTINGS
     * is for this server only and is ignored in site/config.json, so a setting added later is server-only by default.
     */
    public const SITE_ALLOWED = ['base_url', 'mail', 'admin_language', 'output_dir', 'output_swap'];

    /** @return list<string> the settings site/config.json can't set (they come from var/settings.json or .env.php only) */
    public static function serverOnly(): array
    {
        return array_values(array_diff(self::SETTINGS, self::SITE_ALLOWED));
    }

    /** The mail keys the admin may set (mail.transport, mail.from, mail.from_name). */
    public const MAIL_SETTINGS = ['transport', 'from', 'from_name'];

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $file = $this->varDir . '/settings.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $data = is_array($data) ? array_intersect_key($data, array_flip(self::SETTINGS)) : [];
        if (isset($data['mail'])) {
            $data['mail'] = array_intersect_key((array) $data['mail'], array_flip(self::MAIL_SETTINGS));
        }
        return $data;
    }

    /**
     * Checks and normalises a site address typed by a person: https://www.example.hu, no path.
     * @throws LouException
     */
    public static function normalizeBaseUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        $p = parse_url($url);
        if (!$p || !in_array($p['scheme'] ?? '', ['http', 'https'], true) || empty($p['host'])
            || isset($p['user']) || isset($p['query']) || isset($p['fragment']) || ($p['path'] ?? '') !== '') {
            throw new LouException('The site address must look like https://www.example.hu (no path)');
        }
        return strtolower($p['scheme'] . '://' . $p['host']) . (isset($p['port']) ? ':' . $p['port'] : '');
    }

    /** True when base_url is set to something other than the example placeholder (example.com/.org/.net). */
    public function baseUrlConfigured(): bool
    {
        $host = strtolower((string) parse_url((string) $this->config['base_url'], PHP_URL_HOST));
        return $host !== '' && !preg_match('/(^|\.)example\.(com|org|net)$/', $host);
    }

    /**
     * Absolute site address for links Lou hands out (previews, share links, bridge URLs): base_url when it is
     * configured, otherwise the address of the current request, so a forgotten placeholder never sends people
     * to example.com. Built pages (sitemap, hreflang) still use base_url only.
     * In the desktop profile the request's address wins: the site people look at is the local copy Lou Desktop
     * serves on this computer, not the published one at base_url.
     */
    public function siteUrl(?Http\Request $req = null): string
    {
        if ($req !== null && $req->origin() !== '' && $this->isDesktop()) {
            return $req->origin();
        }
        if ($this->baseUrlConfigured()) {
            return rtrim((string) $this->config['base_url'], '/');
        }
        return $req?->origin() ?: rtrim((string) $this->config['base_url'], '/');
    }

    /** A folder name for the endpoints: one path segment, no dot files, nothing that clashes with assets. */
    public static function validEndpointDir(string $dir): bool
    {
        return (bool) preg_match('/^[a-z0-9_][a-z0-9_-]{1,39}$/', $dir) && $dir !== 'assets';
    }

    /**
     * Web path of an endpoint file or folder, e.g. endpoint('admin.php') = /_app/admin.php, endpoint() = /_app.
     * The folder is the endpoint_dir setting (see NEUTRAL_ENDPOINT_DIR).
     */
    public function endpoint(string $file = ''): string
    {
        return '/' . $this->config['endpoint_dir'] . ($file === '' ? '' : '/' . ltrim($file, '/'));
    }

    /** A secret admin address segment: lowercase letters, digits, _ and -, 12 to 64 characters, so it can't be guessed. */
    public static function validAdminSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9_-]{11,63}$/', $slug);
    }

    /** A fresh random admin address segment: 20 characters of a-z and 0-9 (about 100 bits). */
    public static function newAdminSlug(): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $slug = '';
        foreach (str_split(random_bytes(20)) as $byte) {
            $slug .= $chars[ord($byte) % 36];
        }
        return $slug;
    }

    /**
     * The secret admin address segment, or null when the admin is at the old address (admin.php).
     * 'admin_slug' in .env.php wins over var/settings.json (Settings → Security), so a lost address can always be
     * recovered or changed over FTP; 'admin_slug' => false there turns the secret address off.
     */
    public function adminSlug(): ?string
    {
        $env = $this->envAdminSlug();
        $slug = $env ?? ($this->config['admin_slug'] ?? null);
        if ($slug === false || $slug === null || $slug === '') {
            return null;
        }
        if (!is_string($slug) || !self::validAdminSlug($slug)) {
            throw new LouException('admin_slug must be 12-64 lowercase letters, digits, _ or -');
        }
        return $slug;
    }

    /** True when .env.php sets admin_slug, so the admin page can't change it. */
    public function adminSlugFromEnv(): bool
    {
        return $this->envAdminSlug() !== null;
    }

    /** admin_slug from .env.php: a string, false (off), or null when the file doesn't set it. */
    private function envAdminSlug(): string|false|null
    {
        if ($this->envSlug === []) {
            $values = Env::readFile($this->envFile());
            $v = array_key_exists('admin_slug', $values) ? $values['admin_slug'] : null;
            if ($v !== null && $v !== false && !is_string($v)) {
                throw new LouException("admin_slug in .env.php must be a string, or false for the old admin address");
            }
            $this->envSlug = [$v];
        }
        return $this->envSlug[0];
    }

    /** @var array{0?: string|false|null} cache of envAdminSlug() */
    private array $envSlug = [];

    /** The usual install: a web server runs the admin, forms and MCP endpoints. */
    public const PROFILE_SERVER = 'server';
    /**
     * Lou Desktop: the site is edited on a computer and published as plain static files, so nothing of Lou runs at
     * visit time. Set with 'profile' => 'desktop' in .env.php, by the desktop app (never by the site).
     */
    public const PROFILE_DESKTOP = 'desktop';

    /** 'server' or 'desktop', from 'profile' in .env.php (server when unset). */
    public function profile(): string
    {
        if ($this->profile === null) {
            $v = Env::readFile($this->envFile())['profile'] ?? self::PROFILE_SERVER;
            if (!in_array($v, [self::PROFILE_SERVER, self::PROFILE_DESKTOP], true)) {
                throw new LouException("profile in .env.php must be 'server' or 'desktop', not " . json_encode($v));
            }
            $this->profile = $v;
        }
        return $this->profile;
    }

    private ?string $profile = null;

    /** True in Lou Desktop: no server endpoints, no server-only features (see App::PROFILE_DESKTOP). */
    public function isDesktop(): bool
    {
        return $this->profile() === self::PROFILE_DESKTOP;
    }

    /** Web path of the admin: /_app/<secret> when it has a secret address, else /_app/admin.php. */
    public function adminPath(): string
    {
        $slug = $this->adminSlug();
        return $this->endpoint($slug ?? 'admin.php');
    }

    public function outputDir(): string
    {
        $dir = (string) $this->config['output_dir'];
        return str_starts_with($dir, '/') ? rtrim($dir, '/') : $this->root . '/' . trim($dir, '/');
    }

    /** Path to the secrets file (outside the web root, never committed). */
    public function envFile(): string
    {
        return $this->root . '/.env.php';
    }

    /** Secrets saved in the admin (SMTP). Outside the web root, mode 0600, never in backups. They override .env.php. */
    public function secretsFile(): string
    {
        return $this->varDir . '/secrets.json';
    }

    public function databaseFile(): string
    {
        return $this->varDir . '/lou.sqlite';
    }
}
