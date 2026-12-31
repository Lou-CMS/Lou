<?php

declare(strict_types=1);

namespace Lou\Plugin;

use Lou\App;
use Lou\Content\Page;
use Lou\Content\Site;
use Lou\Db\Database;
use Lou\Env;
use Lou\Integrations;
use Lou\Problems\ProblemLog;
use Lou\Settings;
use Lou\Template\Internals;
use Lou\View;

/**
 * What a plugin's code gets from Lou: the install, its own settings, the database (with its migrations run), the
 * mailer and outside services (Integrations), and the problem log. Plugins get this instead of the admin or the
 * builder, so they don't reach into core internals.
 */
final class Context
{
    private ?Database $db = null;
    private ?Integrations $integrations = null;

    public function __construct(
        public readonly App $app,
        public readonly Manifest $plugin,
        private readonly Plugins $plugins,
    ) {
    }

    /** The database, with this plugin's migrations applied. Pass one to share an open connection. */
    public function db(?Database $db = null): Database
    {
        if ($db !== null) {
            $this->db = $db;
        }
        $this->db ??= new Database($this->app->databaseFile());
        $this->plugins->migrate($this->db, $this->plugin->id);
        return $this->db;
    }

    public function integrations(): Integrations
    {
        return $this->integrations ??= new Integrations($this->app, Env::load($this->app));
    }

    /** For tests and callers that already have one (with a fake mailer or HTTP client). */
    public function useIntegrations(Integrations $integrations): void
    {
        $this->integrations = $integrations;
    }

    /**
     * This plugin's server settings: plugins.<id>.settings in var/settings.json (admin-only, assistants can't change it).
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return (array) (Settings::read($this->app)['plugins'][$this->plugin->id]['settings'] ?? []);
    }

    /** @param array<string, mixed> $values */
    public function saveSettings(array $values, ?callable $then = null): bool
    {
        $id = $this->plugin->id;
        return Settings::update($this->app, static function (array $s) use ($id, $values): array {
            $s['plugins'][$id]['settings'] = $values;
            return $s;
        }, $then);
    }

    /** What this plugin declared with Registry::siteOptions(). @return array<string, array{label: string, default: bool|string, choices: array<string, string>}> */
    public function siteOptionDefs(): array
    {
        return $this->plugins->registry()->siteOptionDefs()[$this->plugin->id] ?? [];
    }

    /**
     * The values of the plugin's site options (see SiteOptions). $site is the site being built or shown: template helpers
     * pass $ctx->site($v)->app, so a preview shows its draft's values. Without it, the live site's.
     * @return array<string, bool|string>
     */
    public function siteOptions(?App $site = null): array
    {
        return SiteOptions::values($this->siteOptionDefs(), $this->settings(), SiteOptions::read(($site ?? $this->app)->siteDir)[$this->plugin->id] ?? null);
    }

    /**
     * For the plugin's template helpers: the site a View renders (a preview's draft, the live site), with its build
     * warnings, paths and strings. Templates themselves only get $v->site, which hands out none of this.
     */
    public function site(View $v): Site
    {
        return Internals::site($v);
    }

    /** For the plugin's template helpers: the page a View renders. */
    public function page(View $v): Page
    {
        return Internals::page($v);
    }

    public function problems(): ProblemLog
    {
        return ProblemLog::for($this->app);
    }

    /** What enabled plugins added to an extension point (Registry::extend()), in load order. @return list<mixed> */
    public function extensions(string $name): array
    {
        return $this->plugins->registry()->extensions($name);
    }

    /** Another enabled plugin's context (e.g. Newsletter talking to Forms), or null when it is off. */
    public function other(string $id): ?self
    {
        return $this->plugins->context($id);
    }
}
