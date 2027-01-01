<?php

declare(strict_types=1);

namespace Lou\Plugin\Central;

use Lou\App;
use Lou\LouException;
use Lou\Support\Fs;

/**
 * The connection to one Lou Central, in var/plugins/central/link.json (not in the database, so restoring a backup
 * doesn't bring back an old one). Nothing in it is a secret: Central keeps the private key, and a code is only
 * stored as a hash.
 *
 *   code        {hash, expires, by, url, allow}: a code waiting to be used, and this site's address as the admin saw it
 *   connection  {id, key, name, address, by, url, at, allow, last}: Central's public key and what it may ask for
 *   seen        one-time number => when it was used, so a recorded request can't be sent again
 *   cert        {at, expires}: the site's certificate, looked up now and then (see Status)
 */
final class Link
{
    /** Seconds a code can be used. */
    public const CODE_TTL = 900;

    /** Seconds the clocks of Central and this server may differ. */
    public const CLOCK = 300;

    /** Put before what is signed, so a signature made for something else is never valid here. */
    public const PREFIX = "lou-central-1\n";

    /** What a connection may ask for: only the state, or also backups and updates (see Work). An admin decides. */
    public const ALLOW = ['status'];
    public const ALLOW_WORK = ['status', 'backup', 'update'];

    private readonly string $file;

    public function __construct(private readonly App $app, private readonly ?int $now = null)
    {
        $this->file = $app->varDir . '/plugins/central/link.json';
    }

    public function time(): int
    {
        return $this->now ?? time();
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return is_file($this->file) ? Fs::readJson($this->file) : [];
    }

    /** @return ?array<string, mixed> */
    public function connection(): ?array
    {
        $c = $this->data()['connection'] ?? null;
        return is_array($c) ? $c : null;
    }

    /**
     * This site's address: the one in its settings, else the one the admin used when connecting. Never the one a request
     * was sent to, because whoever sends it chooses that, and Status connects to this address.
     */
    public function siteUrl(): string
    {
        $set = rtrim((string) $this->app->config['base_url'], '/');
        return $this->app->baseUrlConfigured() ? $set : (string) ($this->connection()['url'] ?? $set);
    }

    /** When the waiting code stops working, or null when none is waiting. */
    public function codeUntil(): ?int
    {
        $until = (int) ($this->data()['code']['expires'] ?? 0);
        return $until > $this->time() ? $until : null;
    }

    /** A new code, shown once. An older one stops working. The current connection stays until the code is used. */
    public function newCode(string $by, string $url, bool $work = false): string
    {
        $code = '';
        for ($i = 0; $i < 24; $i++) {
            $code .= 'abcdefghjkmnpqrstuvwxyz23456789'[random_int(0, 30)];   // about 119 bits, no look-alikes
        }
        $this->change(function (array $d) use ($code, $by, $url, $work): array {
            $d['code'] = ['hash' => hash('sha256', $code), 'expires' => $this->time() + self::CODE_TTL, 'by' => $by, 'url' => $url,
                'allow' => $work ? self::ALLOW_WORK : self::ALLOW];
            return $d;
        });
        return $code;
    }

    /**
     * Uses up the code and stores the connection, replacing an earlier one.
     * @return ?array<string, mixed> the connection, or null when the code is wrong, used or too old
     */
    public function connect(string $code, string $key, string $name, string $address): ?array
    {
        $made = null;
        $this->change(function (array $d) use ($code, $key, $name, $address, &$made): ?array {
            $wait = (array) ($d['code'] ?? []);
            if ((int) ($wait['expires'] ?? 0) <= $this->time() || !hash_equals((string) ($wait['hash'] ?? ''), hash('sha256', $code))) {
                return null;
            }
            $made = ['id' => bin2hex(random_bytes(16)), 'key' => base64_encode($key), 'name' => $name, 'address' => $address,
                'by' => (string) $wait['by'], 'url' => (string) $wait['url'], 'at' => $this->time(), 'allow' => (array) ($wait['allow'] ?? self::ALLOW), 'last' => null];
            return ['connection' => $made] + array_diff_key($d, ['code' => 1, 'seen' => 1]);
        });
        return $made;
    }

    /** Whether the connected Central may make backups and install updates. */
    public function allowsWork(): bool
    {
        return in_array('update', (array) ($this->connection()['allow'] ?? []), true);
    }

    public function allowWork(bool $work): void
    {
        $this->change(static function (array $d) use ($work): ?array {
            if (!isset($d['connection'])) {
                return null;
            }
            $d['connection']['allow'] = $work ? self::ALLOW_WORK : self::ALLOW;
            return $d;
        });
    }

    /** Notes a request of the connection $id. False when it was made before, or the connection has just ended. */
    public function used(string $id, string $once): bool
    {
        $ok = false;
        $this->change(function (array $d) use ($id, $once, &$ok): ?array {
            // kept for longer than a request's time is accepted
            $seen = array_filter((array) ($d['seen'] ?? []), fn (mixed $at): bool => (int) $at > $this->time() - 3 * self::CLOCK);
            if (($d['connection']['id'] ?? null) !== $id || isset($seen["n$once"])) {
                return null;
            }
            $ok = true;
            $d['seen'] = $seen + ["n$once" => $this->time()];
            $d['connection']['last'] = $this->time();
            return $d;
        });
        return $ok;
    }

    /** Ends the connection (and a waiting code). @return ?array<string, mixed> what was connected */
    public function disconnect(): ?array
    {
        $was = $this->connection();
        $this->change(static fn (array $d): array => array_diff_key($d, ['connection' => 1, 'code' => 1, 'seen' => 1]));
        return $was;
    }

    /** @param array{at: int, expires: ?int} $cert */
    public function saveCert(array $cert): void
    {
        $this->change(static fn (array $d): array => ['cert' => $cert] + $d);
    }

    /** @param callable(array<string, mixed>): ?array<string, mixed> $fn returns the new contents, or null to leave them */
    private function change(callable $fn): void
    {
        Fs::ensureDir(dirname($this->file));
        $h = fopen(dirname($this->file) . '/link.lock', 'c');
        if ($h === false || !flock($h, LOCK_EX)) {
            throw new LouException('Cannot lock ' . $this->file);
        }
        try {
            $new = $fn($this->data());
            if ($new !== null) {
                Fs::writeJson($this->file, $new);
            }
        } finally {
            flock($h, LOCK_UN);
            fclose($h);
        }
    }
}
