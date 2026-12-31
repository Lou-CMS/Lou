<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

use Lou\Support\Fs;

/**
 * What happened so far, in var/plugins/scheduled-backups/state.json. Not in the database, because restoring a backup
 * brings back an older database, which would forget (or wrongly remember) which copies exist elsewhere.
 *
 *   slot      the last planned time that was dealt with
 *   last      the last run: {at, file, size, error, vars}
 *   retry     after a failed run: when to try again, and tries: how many failed in a row
 *   cron      when `php lou scheduled-backups run` last ran (the page says whether the cron job works)
 *   copies    "<place>|<file>" => {place, file, size, made, status, tries, next, ref, at, error, vars}
 *             status: waiting, sending (also: was cut off), sent, failed (given up)
 *
 * Only a run writes it, holding the lock.
 */
final class State
{
    /** @var array<string, mixed> */
    public array $data;

    public function __construct(private readonly string $dir)
    {
        $this->data = is_file("$dir/state.json") ? Fs::readJson("$dir/state.json") : [];
        $this->data['copies'] = (array) ($this->data['copies'] ?? []);
    }

    public function save(): void
    {
        Fs::writeJson("$this->dir/state.json", $this->data);
    }

    /**
     * Runs $fn with this state, fresh from disk, while nothing else can. Returns false when another run is busy.
     * The lock goes away with the process, so a run that was killed never blocks the next one.
     * @param callable(self): void $fn
     */
    public static function locked(string $dir, callable $fn): bool
    {
        Fs::ensureDir($dir);
        $h = fopen("$dir/run.lock", 'c');
        if ($h === false || !flock($h, LOCK_EX | LOCK_NB)) {
            return false;
        }
        try {
            $fn(new self($dir));
            return true;
        } finally {
            flock($h, LOCK_UN);
            fclose($h);
        }
    }

    /** @return array<string, array<string, mixed>> the copies for one place, newest backup first */
    public function copiesOf(string $place): array
    {
        $c = array_filter($this->data['copies'], static fn (array $c): bool => $c['place'] === $place);
        uasort($c, static fn (array $a, array $b): int => [$b['made'], $b['file']] <=> [$a['made'], $a['file']]);
        return $c;
    }
}
