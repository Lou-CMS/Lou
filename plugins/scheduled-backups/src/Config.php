<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

use Lou\Backup\Backup;
use Lou\LouException;
use Lou\Plugin\Context;
use Lou\Support\Fs;

/**
 * What the admin set up. The schedule and the places are plugins.scheduled-backups.settings in var/settings.json; the
 * passwords, keys and tokens are in var/plugins/scheduled-backups/secrets.json (0600), which no backup holds.
 *
 *   {"on": true, "since": 1798700000, "schedule": {"every": "day", "time": "03:00", …}, "parts": ["content", …], "keep": 7,
 *    "places": [{"id": "a1b2c3d4", "type": "ftp", "name": "Office server", "keep": 14, "host": …}]}
 */
final class Config
{
    public const KEEP = 7;

    public function __construct(private readonly Context $c)
    {
    }

    /** The plugin's own folder in var/, closed to the web like the rest of var/. */
    public function dir(): string
    {
        return $this->c->app->varDir . '/plugins/scheduled-backups';
    }

    public function on(): bool
    {
        return ($this->c->settings()['on'] ?? false) === true;
    }

    /** When the schedule was saved: planned times before that don't count as missed. */
    public function since(): int
    {
        return (int) ($this->c->settings()['since'] ?? 0);
    }

    public function schedule(): Schedule
    {
        return Schedule::fromArray((array) ($this->c->settings()['schedule'] ?? []));
    }

    /** @return list<string> */
    public function parts(): array
    {
        $parts = array_values(array_intersect(Backup::PARTS, (array) ($this->c->settings()['parts'] ?? [])));
        return $parts ?: Backup::defaultParts();
    }

    /** How many scheduled backups stay on this server. */
    public function keep(): int
    {
        return max(1, (int) ($this->c->settings()['keep'] ?? self::KEEP));
    }

    /** @return array<array-key, array<string, mixed>> id => place. An id of digits only comes back as a number: cast it. */
    public function places(): array
    {
        $out = [];
        foreach ((array) ($this->c->settings()['places'] ?? []) as $p) {
            if (is_array($p) && preg_match('/^[a-f0-9]{8}$/', (string) ($p['id'] ?? '')) && isset(Places::NAMES[$p['type'] ?? ''])) {
                $out[$p['id']] = $p;
            }
        }
        return $out;
    }

    /** @param array<string, mixed> $values */
    public function save(array $values): void
    {
        $this->c->saveSettings($values + $this->c->settings());
    }

    /** Adds or replaces a place. @param array<string, mixed> $place */
    public function savePlace(array $place): void
    {
        $this->save(['places' => array_values([(string) $place['id'] => $place] + $this->places())]);
    }

    /** Forgets a place and its secrets. Copies already there stay. */
    public function removePlace(string $id): void
    {
        $this->save(['places' => array_values(array_diff_key($this->places(), [$id => 1]))]);
        $this->saveSecrets($id, null);
    }

    /** The password backups are encrypted with, or null. */
    public function password(): ?string
    {
        $p = $this->read()['password'] ?? null;
        return is_string($p) && $p !== '' ? $p : null;
    }

    public function savePassword(?string $password): void
    {
        $all = $this->read();
        unset($all['password']);
        $this->write($password === null ? $all : ['password' => $password] + $all);
    }

    /** @return array<string, mixed> a place's secrets */
    public function secrets(string $id): array
    {
        return (array) ($this->read()['places'][$id] ?? []);
    }

    /** Replaces a place's secrets (null: removes them). @param array<string, mixed>|null $values */
    public function saveSecrets(string $id, ?array $values): void
    {
        $all = $this->read();
        unset($all['places'][$id]);
        if ($values !== null) {
            $all['places'][$id] = $values;
        }
        $this->write($all);
    }

    private function file(): string
    {
        return $this->dir() . '/secrets.json';
    }

    /** @return array<string, mixed> */
    private function read(): array
    {
        return is_file($this->file()) ? Fs::readJson($this->file()) : [];
    }

    /** @param array<string, mixed> $data */
    private function write(array $data): void
    {
        Fs::ensureDir($this->dir());
        $tmp = $this->file() . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $old = umask(0077);   // owner-only before anything is written to it
        try {
            $ok = @file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n") !== false;
        } finally {
            umask($old);
        }
        if (!$ok || !@rename($tmp, $this->file())) {
            @unlink($tmp);
            throw new LouException('The password could not be saved. Check the file permissions of var/.');
        }
    }
}
