<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

use Lou\Backup\Backup;
use Lou\Build\BuildLock;
use Lou\LouException;
use Lou\Plugin\Context;
use Lou\Support\Str;

/**
 * One round of work: make a backup if one is due, send the copies that are waiting, delete what is too old. Started
 * by cron (php lou scheduled-backups run), after an admin page went out, or by "Back up now".
 *
 * Every step is written down before and after it happens, so a round that the server cuts off half-way goes on in the
 * next one. Only files this plugin made are ever deleted: on this server the scheduled-*.zip ones, elsewhere exactly the
 * copies it noted when it sent them (it never lists a folder and guesses).
 */
final class Runner
{
    /** Seconds until the next try, after the 1st, 2nd… failed one. After the last, the copy is given up. */
    public const RETRY = [600, 3600, 3 * 3600, 6 * 3600];

    private readonly Config $config;
    /** @var callable(array<string, mixed>): Destination */
    private $open;

    /** @param ?callable(array<string, mixed>): Destination $open how to reach a place (tests pass their own) */
    public function __construct(private readonly Context $c, private readonly ?int $now = null, ?callable $open = null)
    {
        $this->config = new Config($c);
        $this->open = $open ?? fn (array $place): Destination => Places::open($place, $this->config);
    }

    private function time(): int
    {
        return $this->now ?? time();
    }

    /** Whether run() would do anything now. Cheap: asked after every admin page. */
    public function hasWork(): bool
    {
        $s = new State($this->config->dir());
        return $this->due($s) || $this->ready($s) !== [];
    }

    /** The planned time that still needs its backup, or null. */
    public function missed(State $s): ?int
    {
        if (!$this->config->on()) {
            return null;
        }
        $slot = $this->config->schedule()->last($this->time());
        return $slot > max((int) ($s->data['slot'] ?? 0), $this->config->since()) ? $slot : null;
    }

    private function due(State $s): bool
    {
        return $this->missed($s) !== null && $this->time() >= (int) ($s->data['retry'] ?? 0);
    }

    /**
     * @param bool $force make a backup now, whatever the schedule says
     * @param bool $send also send copies (false: leave that to the next round)
     * @param bool $cron note that the cron job works
     * @return ?string the backup that was made
     * @throws LouException when another round is busy, or (with $force) when the backup failed
     */
    public function run(bool $force = false, bool $send = true, bool $cron = false): ?string
    {
        $made = null;
        $failed = null;
        $free = State::locked($this->config->dir(), function (State $s) use ($force, $send, $cron, &$made, &$failed): void {
            if ($cron) {
                $s->data['cron'] = $this->time();
                $s->save();
            }
            if ($force || $this->due($s)) {
                try {
                    $made = $this->backup($s);
                } catch (\Throwable $e) {
                    $failed = $e;
                }
            }
            if ($send) {
                $this->send($s);
            }
        });
        if (!$free) {
            if ($force) {
                throw new LouException('A backup is already being made or sent. Try again in a few minutes.');
            }
            return null;
        }
        if ($force && $failed !== null) {
            throw $failed;
        }
        return $made;
    }

    // ------------------------------------------------------------------ this server

    private function backup(State $s): string
    {
        $slot = $this->missed($s);
        try {
            $file = $this->create();
        } catch (\Throwable $e) {
            $tries = (int) ($s->data['tries'] ?? 0) + 1;
            $s->data = ['tries' => $tries, 'retry' => $this->time() + self::RETRY[min($tries, count(self::RETRY)) - 1],
                'last' => ['at' => $this->time(), 'file' => null] + self::error($e)] + $s->data;
            $s->save();
            $this->c->problems()->exception('scheduled-backups', $e, 'backup-failed');
            throw $e;
        }
        $name = basename($file);
        $s->data = ['slot' => $slot ?? (int) ($s->data['slot'] ?? 0), 'tries' => 0, 'retry' => 0,
            'last' => ['at' => $this->time(), 'file' => $name, 'size' => (int) filesize($file)]] + $s->data;
        foreach ($this->config->places() as $id => $place) {
            $id = (string) $id;   // PHP turns an id of digits only into a number as an array key
            if (Places::ready($place, $this->config)) {
                $s->data['copies']["$id|$name"] = ['place' => $id, 'file' => $name, 'size' => (int) filesize($file), 'made' => $this->time(),
                    'status' => 'waiting', 'tries' => 0, 'next' => 0];
            }
        }
        $s->save();
        $this->pruneHere($s);
        return $file;
    }

    private function create(): string
    {
        $app = $this->c->app;
        $backup = new Backup($app);
        $parts = $this->config->parts();
        $need = array_sum(array_intersect_key($backup->sizes(), array_flip($parts)));
        $free = function_exists('disk_free_space') ? @disk_free_space($app->varDir) : false;   // some hosts block it
        if ($free !== false && $free < $need * 1.05 + 5 * 1048576) {
            throw new LouException('There is not enough free disk space for a backup: it can take up to {need} MB, and {free} MB is free.', [],
                ['need' => (int) ceil($need / 1048576), 'free' => (int) floor($free / 1048576)]);
        }
        // leftovers of a backup that was cut off (ZipArchive writes next to the file, then renames)
        foreach (glob($backup->backupDir() . '/scheduled-*.zip.*') ?: [] as $old) {
            if ((int) @filemtime($old) < time() - 86400) {
                @unlink($old);
            }
        }
        $file = $backup->backupDir() . '/' . $this->fileName();
        // not while a publish is replacing the files
        BuildLock::run($app, fn (): string => $backup->create($file, $this->config->password(), null, $parts));
        return $file;
    }

    /**
     * A name nobody can guess: letters, digits and dashes only (Str::slug), so it can't leave the backups folder.
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     * @psalm-taint-escape header
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     * @psalm-taint-escape url_scheme
     */
    private function fileName(): string
    {
        return 'scheduled-' . Str::slug((string) $this->c->app->config['name'], 'site') . '-' . gmdate('Ymd-His', $this->time())
            . '-' . bin2hex(random_bytes(6)) . '.zip';
    }

    /** Keeps the newest scheduled backups on this server. One whose copy still has to be sent stays until it is. */
    private function pruneHere(State $s): void
    {
        $dir = (new Backup($this->c->app))->backupDir();
        $files = glob("$dir/scheduled-*.zip") ?: [];
        usort($files, static fn (string $a, string $b): int => [Backup::madeAt($b), $b] <=> [Backup::madeAt($a), $a]);
        $needed = [];
        foreach ($s->data['copies'] as $c) {
            if (in_array($c['status'], ['waiting', 'sending'], true)) {
                $needed[$c['file']] = true;
            }
        }
        foreach (array_slice($files, $this->config->keep()) as $f) {
            if (!isset($needed[basename($f)])) {
                @unlink($f);
            }
        }
    }

    // ------------------------------------------------------------------ elsewhere

    /** @return list<string> the keys of the copies to send now, oldest backup first */
    private function ready(State $s): array
    {
        $places = $this->config->places();
        $c = array_filter($s->data['copies'], fn (array $c): bool => isset($places[$c['place']])
            && in_array($c['status'], ['waiting', 'sending'], true) && $c['next'] <= $this->time());
        uasort($c, static fn (array $a, array $b): int => [$a['made'], $a['file']] <=> [$b['made'], $b['file']]);
        return array_keys($c);
    }

    private function send(State $s): void
    {
        $places = $this->config->places();
        $before = $s->data['copies'];
        // copies for places that were removed
        $s->data['copies'] = array_filter($before, static fn (array $c): bool => isset($places[$c['place']]));
        if ($s->data['copies'] !== $before) {
            $s->save();
        }
        $dir = (new Backup($this->c->app))->backupDir();
        $touched = [];
        foreach ($this->ready($s) as $key) {
            $c = $s->data['copies'][$key];
            $file = $dir . '/' . $c['file'];
            if (!Backup::validName($c['file']) || !is_file($file)) {
                unset($s->data['copies'][$key]);   // deleted here before it could be sent
                $s->save();
                continue;
            }
            if ($c['tries'] > count(self::RETRY)) {
                // the last try never came back (the server cut it off)
                $this->failed($s, $key, new SendError('The server stopped the upload before it was finished. A cron job has more time than a page.'));
                continue;
            }
            // written down first: a try that the server cuts off counts too
            $s->data['copies'][$key] = ['status' => 'sending', 'tries' => $c['tries'] + 1,
                'next' => $this->time() + self::RETRY[min($c['tries'], count(self::RETRY) - 1)],
                'error' => 'The server stopped the upload before it was finished. A cron job has more time than a page.', 'vars' => []] + $c;
            $s->save();
            try {
                $ref = ($this->open)($places[$c['place']])->send($file, $c['file']);
                $s->data['copies'][$key] = ['status' => 'sent', 'ref' => $ref, 'at' => $this->time(), 'next' => 0]
                    + array_diff_key($c, ['error' => 1, 'vars' => 1]);
                $s->save();
                $touched[$c['place']] = true;
            } catch (\Throwable $e) {
                $this->failed($s, $key, $e);
            }
        }
        foreach (array_keys($touched) as $id) {
            $this->pruneThere($s, $places[$id]);
        }
        if ($touched) {
            $this->pruneHere($s);
        }
    }

    private function failed(State $s, string $key, \Throwable $e): void
    {
        $c = $s->data['copies'][$key];
        $over = $c['tries'] > count(self::RETRY);
        $s->data['copies'][$key] = ['status' => $over ? 'failed' : 'waiting', 'at' => $this->time()] + self::error($e) + $c;
        $s->save();
        if ($over || !$e instanceof LouException) {
            $this->c->problems()->exception('scheduled-backups', $e, 'backup-not-sent');
        }
    }

    /** Keeps the newest copies at a place (0: all of them), and forgets old failures once a newer copy arrived. */
    private function pruneThere(State $s, array $place): void
    {
        $keep = (int) ($place['keep'] ?? 0);
        $sent = 0;
        foreach ($s->copiesOf((string) $place['id']) as $key => $c) {
            if ($c['status'] === 'failed' && $sent > 0) {
                unset($s->data['copies'][$key]);
            } elseif ($c['status'] === 'sent' && ++$sent > $keep && $keep > 0) {
                try {
                    ($this->open)($place)->delete((string) $c['ref']);
                    unset($s->data['copies'][$key]);
                } catch (\Throwable) {
                    break;   // the place is unreachable or refuses: tried again after the next copy
                }
            }
        }
        $s->save();
    }

    /** @return array{error: string, vars: array<string, string|int>} */
    private static function error(\Throwable $e): array
    {
        return $e instanceof LouException ? ['error' => $e->text, 'vars' => $e->vars]
            : ['error' => 'Something went wrong. Dashboard → Site health has the details.', 'vars' => []];
    }
}
