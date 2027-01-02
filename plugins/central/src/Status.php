<?php

declare(strict_types=1);

namespace Lou\Plugin\Central;

use Lou\Admin\AdminAccess;
use Lou\Admin\I18n;
use Lou\Admin\Users;
use Lou\App;
use Lou\Backup\Backup;
use Lou\Bridge\McpSwitch;
use Lou\Build\Job;
use Lou\Build\Maintenance;
use Lou\Content\History;
use Lou\Content\Workspace;
use Lou\Plugin\Context;
use Lou\Plugin\Manager;
use Lou\Plugin\Plugins;
use Lou\Problems\ProblemLog;
use Lou\Problems\Reporter;
use Lou\Setup\Updater;

/**
 * What Lou Central is told: numbers, versions, dates and where the admin is. No page contents, no names or addresses of people, nothing
 * visitors sent. Problem texts are the ones from Site health, which Lou stores without personal data, paths and keys.
 * A part that can't be read is null, and the others are still sent.
 */
final class Status
{
    private const PROBLEMS = 20;

    /** Seconds before the certificate is looked at again, and after a failed look. */
    private const CERT_EVERY = 43200;
    private const CERT_RETRY = 3600;

    /** For tests: fn(string $host, int $port): ?int, instead of a connection to it. */
    public static ?\Closure $certificate = null;

    public function __construct(private readonly Context $c, private readonly Link $link)
    {
    }

    /** @return array<string, mixed> */
    public function collect(): array
    {
        $app = $this->c->app;
        $parts = [
            'site'        => fn (): array => ['name' => (string) $app->config['name'], 'url' => $this->link->siteUrl(), 'languages' => array_values((array) $app->config['languages'])],
            'versions'    => fn (): array => ['lou' => App::VERSION, 'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION],
            'allow'       => fn (): array => array_values((array) ($this->link->connection()['allow'] ?? [])),
            'admin'       => fn (): array => ['url' => $this->adminUrl()],
            'update'      => $this->update(...),
            'plugins'     => $this->plugins(...),
            'problems'    => $this->problems(...),
            'backups'     => $this->backups(...),
            'disk'        => $this->disk(...),
            'certificate' => fn (): array => ['expires' => $this->certificate($this->link->siteUrl())],
            'publishing'  => $this->publishing(...),
            'messages'    => fn (): ?array => $this->c->other('forms') === null ? null
                : ['unread' => (int) $this->c->db()->run('SELECT COUNT(*) FROM submissions WHERE read_at IS NULL')->fetchColumn()],
            'security'    => $this->security(...),
            'maintenance' => static function () use ($app): array {
                $s = (new Maintenance($app))->state();
                return ['on' => $s['on'], 'until' => $s['on'] ? $s['until'] : null];
            },
        ];
        $out = ['at' => $this->link->time()];
        foreach ($parts as $name => $fn) {
            try {
                $out[$name] = $fn();
            } catch (\Throwable $e) {
                $out[$name] = null;
                $this->c->problems()->exception('plugin:central', $e);
            }
        }
        return $out;
    }

    /**
     * Where the admin is, so Lou Central can link to it: also when it has a secret or a separate address. Knowing it
     * doesn't let anyone in. Null when admin_host is set to something that isn't a host name.
     */
    private function adminUrl(): ?string
    {
        $access = new AdminAccess($this->c->app);
        if ($access->host() === 'invalid.invalid') {
            return null;
        }
        return ($access->origin() ?: $this->link->siteUrl()) . $this->c->app->adminPath();
    }

    /** What this site's own daily check for updates found. @return array<string, mixed> */
    private function update(): array
    {
        $u = new Updater($this->c->app);
        $last = $u->lastCheck();
        return [
            'available' => $u->available() ? (string) $last['version'] : null,
            'checked'   => isset($last['checked']) ? (strtotime((string) $last['checked']) ?: null) : null,
            'channel'   => $u->channel(),
            'by_hand'   => $u->blocked() !== null,   // a Git checkout or a deployed copy: it can't install a release itself
        ];
    }

    /** @return list<array{id: string, version: string, on: bool, official: bool, update: ?string}> */
    private function plugins(): array
    {
        $plugins = Plugins::of($this->c->app);
        $updates = (new Manager($this->c->app))->offers()['updates'];
        $out = [];
        foreach ($plugins->installed() as $id => $m) {
            $out[] = ['id' => (string) $id, 'version' => $m->version, 'on' => $plugins->isActive((string) $id), 'official' => $m->official, 'update' => $updates[$id] ?? null];
        }
        return $out;
    }

    /** @return array{new: int, total: int, list: list<array<string, mixed>>} the newest ones, unseen first */
    private function problems(): array
    {
        $log = $this->c->problems();
        $groups = $log->groups();
        usort($groups, static fn (array $a, array $b): int => [!empty($a['seen']), $b['last']] <=> [!empty($b['seen']), $a['last']]);
        $en = I18n::load('en');
        return ['new' => $log->newCount(), 'total' => count($groups), 'list' => array_map(static fn (array $g): array => [
            'id'      => (string) $g['id'],
            'kind'    => (string) $g['kind'],
            'code'    => (string) $g['code'],
            'source'  => (string) $g['source'],
            'text'    => Reporter::sentence($en, $g),
            'message' => mb_strimwidth((string) $g['message'], 0, 300, '…'),
            'count'   => (int) $g['count'],
            'first'   => (int) $g['first'],
            'last'    => (int) $g['last'],
            'seen'    => !empty($g['seen']),
        ], array_slice($groups, 0, self::PROBLEMS))];
    }

    /** @return array{count: int, bytes: int, last: ?int} the backups on this server */
    private function backups(): array
    {
        $all = (new Backup($this->c->app))->all();
        return ['count' => count($all), 'bytes' => array_sum(array_column($all, 'size')), 'last' => $all[0]['created'] ?? null];
    }

    /** @return ?array{free: int, total: int} of the whole disk, which on shared hosting is not the account's own share */
    private function disk(): ?array
    {
        if (!function_exists('disk_free_space') || !function_exists('disk_total_space')) {   // some hosts block them
            return null;
        }
        $free = @disk_free_space($this->c->app->varDir);
        $total = @disk_total_space($this->c->app->varDir);
        return $free === false || $total === false ? null : ['free' => (int) $free, 'total' => (int) $total];
    }

    /** @return array{last: ?int, waiting: bool, unfinished: bool} */
    private function publishing(): array
    {
        $app = $this->c->app;
        $last = (new History($app))->lastFor('');
        return [
            'last'       => $last === null ? null : (strtotime((string) ($last['live_at'] ?? $last['at'])) ?: null),
            'waiting'    => Workspace::staging($app)->hasChanges(),
            'unfinished' => Job::active($app) !== null,
        ];
    }

    /** @return array{admins: int, admins_without_2fa: int, mcp: bool} */
    private function security(): array
    {
        $users = new Users($this->c->app->varDir . '/users.json');
        $admins = array_keys(array_filter($users->all(), static fn (array $u): bool => ($u['role'] ?? '') === 'admin'));
        return [
            'admins'             => count($admins),
            'admins_without_2fa' => count(array_filter($admins, static fn (int|string $name): bool => !$users->hasTotp((string) $name))),
            'mcp'                => (new McpSwitch($this->c->app, $this->c->db()))->state()['enabled'],
        ];
    }

    /** When the site's certificate runs out. Central can't see that from outside, so the site looks at its own address. */
    private function certificate(string $url): ?int
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || !str_starts_with($url, 'https://')) {
            return null;
        }
        $now = $this->link->time();
        $known = (array) ($this->link->data()['cert'] ?? []);
        $expires = $known['expires'] ?? null;
        if ($now - (int) ($known['at'] ?? 0) >= ($expires === null ? self::CERT_RETRY : self::CERT_EVERY)) {
            $expires = (self::$certificate ?? self::readCertificate(...))($host, (int) (parse_url($url, PHP_URL_PORT) ?: 443));
            $this->link->saveCert(['at' => $now, 'expires' => $expires]);
        }
        return $expires === null ? null : (int) $expires;
    }

    private static function readCertificate(string $host, int $port): ?int
    {
        if (!function_exists('stream_socket_client') || !function_exists('openssl_x509_parse')) {
            return null;
        }
        // not verified on purpose: one that has run out has to be readable too, and nothing is sent or trusted
        $context = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host]]);
        $s = @stream_socket_client("ssl://$host:$port", $errno, $error, 5, STREAM_CLIENT_CONNECT, $context);
        if ($s === false) {
            return null;
        }
        $cert = stream_context_get_params($s)['options']['ssl']['peer_certificate'] ?? null;
        fclose($s);
        $data = $cert !== null ? openssl_x509_parse($cert) : false;
        return is_array($data) && isset($data['validTo_time_t']) ? (int) $data['validTo_time_t'] : null;
    }
}
