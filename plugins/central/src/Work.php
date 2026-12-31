<?php

declare(strict_types=1);

namespace Lou\Plugin\Central;

use Lou\App;
use Lou\Backup\Backup;
use Lou\Build\BuildLock;
use Lou\Build\Job;
use Lou\Http\HttpClient;
use Lou\Http\Response;
use Lou\LouException;
use Lou\Plugin\Context;
use Lou\Plugin\Manager;
use Lou\Plugin\Plugins;
use Lou\Problems\Redact;
use Lou\Setup\Updater;
use Lou\Support\Fs;
use Lou\Support\Str;

/**
 * What Lou Central may start, once an admin allowed it: a backup, and an update in short steps. Central asks for one
 * step at a time, all with the same run id:
 *
 *   prepare   looks for updates and says what is in the way (changes nothing)
 *   backup    a backup in var/backups/, like the admin's own
 *   lou       installs the release that prepare found, after the backup
 *   plugins   installs newer versions of the official plugins
 *   rebuild   rebuilds the live site a part at a time, asked for again until it is done
 *
 * Nothing is taken from Central but the step's name. What gets installed comes from Lou's own releases, is checked by
 * the updater like in the admin (signature, never an older version), and is what this site found itself.
 *
 * var/plugins/central/work.json holds the last run: a finished step answers the same again, so Central can repeat a
 * step whose answer got lost. The lock goes away with the process, so a step the server cut off can be repeated too.
 */
final class Work
{
    public const STEPS = ['prepare', 'backup', 'lou', 'plugins', 'rebuild'];

    /** Backups made for Central that stay on the server. Others are never deleted. */
    public const KEEP = 3;

    /** Bytes that have to stay free besides the backup: the release, unpacked twice, and the new build's pages. */
    private const SPARE = 60 * 1048576;

    /** For tests: null is the real thing (the internet, Lou's release key, Job::budget()). */
    public static ?HttpClient $http = null;
    public static ?string $publicKey = null;
    public static ?float $seconds = null;

    private readonly App $app;
    private readonly string $file;
    /** @var array<string, mixed> run, steps (name => answer), job, plugins */
    private array $state = [];

    public function __construct(private readonly Context $c)
    {
        $this->app = $c->app;
        $this->file = $c->app->varDir . '/plugins/central/work.json';
    }

    /**
     * @param string $version the version Central wants installed (step lou): only a check that this is still the one
     * @return array<string, mixed> the answer: done (false: ask again), and what the step found or did
     * @throws LouException when the step failed; it can be asked for again
     */
    public function step(string $step, string $run, string $version = ''): array
    {
        Fs::ensureDir(dirname($this->file));
        $h = fopen(dirname($this->file) . '/work.lock', 'c');
        if ($h === false) {
            throw new LouException('Cannot lock ' . $this->file);
        }
        if (!flock($h, LOCK_EX | LOCK_NB)) {
            fclose($h);
            return ['done' => false, 'busy' => true];
        }
        try {
            $this->state = is_file($this->file) ? Fs::readJson($this->file) : [];
            if (($this->state['run'] ?? null) !== $run) {
                $this->state = ['run' => $run, 'steps' => []];
            }
            if (isset($this->state['steps'][$step])) {
                return ['done' => true] + $this->state['steps'][$step];
            }
            self::keepGoing();
            $answer = match ($step) {
                'prepare' => $this->prepare(),
                'backup'  => $this->backup(),
                'lou'     => $this->lou($version),
                'plugins' => $this->plugins(),
                'rebuild' => $this->rebuild(),
                default   => throw new \LogicException("Unknown step $step"),
            };
            if ($answer['done'] && empty($answer['problem'])) {
                $this->state['steps'][$step] = $answer;
            }
            $this->save();
            return $answer;
        } finally {
            flock($h, LOCK_UN);
            fclose($h);
        }
    }

    /**
     * What an update would install, and the first thing in its way: by-hand, unsigned, publish (one
     * that isn't finished), files (not writable), disk, plugin (this one is too old for the new Lou).
     * @return array<string, mixed>
     */
    private function prepare(): array
    {
        $u = $this->updater();
        $src = $this->app->root . '/src';
        // rebuild: an update before this one was cut off between installing and rebuilding
        $found = ['done' => true, 'lou' => App::VERSION, 'to' => null, 'plugins' => [], 'rebuild' => Updater::needsRebuild($this->app), 'problem' => null];
        $problem = match (true) {
            $u->blocked() !== null => 'by-hand',
            !$u->signaturesChecked() => 'unsigned',
            Job::active($this->app) !== null => 'publish',
            !is_writable($this->app->root) || (is_dir($src) && !is_writable($src)) => 'files',
            !$this->room() => 'disk',
            default => null,
        };
        if ($problem !== null) {
            return ['problem' => $problem] + $found;
        }
        $check = $u->check();
        $to = $check['newer'] ? (string) $check['version'] : null;
        if ($to !== null && Plugins::of($this->app)->get('central')?->fitsLou($to) === false) {
            return ['problem' => 'plugin', 'to' => $to] + $found;   // it would be off afterwards, and nobody could rebuild
        }
        return ['to' => $to, 'plugins' => $this->pluginUpdates()] + $found;
    }

    /** @return array<string, mixed> */
    private function backup(): array
    {
        if (!$this->room()) {
            throw new LouException('There is not enough free disk space for a backup.');
        }
        $backup = new Backup($this->app);
        $dir = $backup->backupDir();
        $file = "$dir/central-" . Str::slug((string) $this->app->config['name'], 'site') . '-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.zip';
        BuildLock::run($this->app, static fn (): string => $backup->create($file));   // not while a publish replaces the files
        $size = (int) filesize($file);
        $mine = glob("$dir/central-*.zip") ?: [];
        usort($mine, static fn (string $a, string $b): int => [$b === $file, Backup::madeAt($b), $b] <=> [$a === $file, Backup::madeAt($a), $a]);
        foreach (array_slice($mine, self::KEEP) as $old) {
            @unlink($old);
        }
        foreach (glob("$dir/central-*.zip.*") ?: [] as $cut) {   // what ZipArchive leaves when it is cut off
            @unlink($cut);
        }
        $this->c->db()->audit('central', 'backup', basename($file), $this->by());
        return ['done' => true, 'size' => $size];
    }

    /** @return array<string, mixed> */
    private function lou(string $version): array
    {
        $this->after('prepare', 'backup');
        $from = (string) $this->state['steps']['prepare']['lou'];
        $to = $this->state['steps']['prepare']['to'];
        if ($to === null || $version !== $to) {
            throw new LouException('This is not the version the site found. Start again.');
        }
        if (App::VERSION === $to) {   // installed, but the process was stopped before it could say so
            return ['done' => true, 'from' => $from, 'to' => $to];
        }
        $u = $this->updater();
        if (($u->lastCheck()['version'] ?? null) !== $to || !$u->signaturesChecked()) {
            throw new LouException('This is not the version the site found. Start again.');
        }
        // the answer is made after the files were replaced, so the classes it needs are loaded before
        $db = $this->c->db();
        class_exists(Response::class);
        class_exists(Redact::class);
        $zip = $u->download();
        try {
            $r = $u->apply($zip);
        } finally {
            @unlink($zip);
        }
        $db->audit('central', 'update', "{$r['from']} → {$r['to']}", $this->by());
        return ['done' => true, 'from' => $r['from'], 'to' => $r['to']];
    }

    /** @return array<string, mixed> */
    private function plugins(): array
    {
        $this->after('prepare', 'backup');
        $until = microtime(true) + (self::$seconds ?? Job::budget());
        $done = (array) ($this->state['plugins'] ?? []);
        $manager = $this->manager();
        $db = $this->c->db();
        class_exists(Response::class);
        foreach ($this->pluginUpdates() as $p) {
            if (isset($done[$p['id']])) {
                throw new LouException('{name} was updated, but the plugin list still offers it.', [], ['name' => $p['id']]);
            }
            if ($done && microtime(true) >= $until) {
                return ['done' => false];
            }
            $m = $manager->installFromIndex($p['id']);
            $done[$p['id']] = ['id' => $p['id'], 'from' => $p['from'], 'to' => $m->version];
            $this->state['plugins'] = $done;
            $this->save();
            $db->audit('central', 'plugin-update', "{$p['id']} {$p['from']} → $m->version", $this->by());
        }
        return ['done' => true, 'plugins' => array_values($done)];
    }

    /** @return array<string, mixed> */
    private function rebuild(): array
    {
        $job = isset($this->state['job']) ? Job::load($this->app, (string) $this->state['job']) : null;
        if ($job === null) {
            $job = Job::active($this->app);   // someone may have pressed Rebuild in the admin
            if ($job !== null && $job->kind() !== Job::REBUILD) {
                throw Job::busy($job);
            }
            $job ??= Job::start($this->app, Job::REBUILD, $this->by());
            $this->state['job'] = $job->id;
            $this->save();
        }
        $job->run(self::$seconds ?? Job::budget(), $this->c->db());
        if ($job->unfinished()) {
            return ['done' => false, 'percent' => $job->percent()];
        }
        if ($job->step() !== 'done') {
            unset($this->state['job']);   // asked again, it starts over
            $this->save();
            throw $job->error() ?? new LouException('The rebuild was cancelled in the admin.');
        }
        return ['done' => true];
    }

    // ------------------------------------------------------------------

    /** @return list<array{id: string, from: string, to: string}> newer versions of the installed official plugins, this one last */
    private function pluginUpdates(): array
    {
        $manager = $this->manager();
        $manager->index()->fetch();
        $out = [];
        foreach ($manager->offers()['updates'] as $id => $to) {
            $out[] = ['id' => (string) $id, 'from' => (string) Plugins::of($this->app)->get((string) $id)?->version, 'to' => $to];
        }
        usort($out, static fn (array $a, array $b): int => [$a['id'] === 'central', $a['id']] <=> [$b['id'] === 'central', $b['id']]);
        return $out;
    }

    private function updater(): Updater
    {
        return new Updater($this->app, self::$http, self::$publicKey);
    }

    /** Doesn't rebuild after each plugin: the last step does it once. */
    private function manager(): Manager
    {
        return new Manager($this->app, self::$http, self::$publicKey, static function (): void {
        });
    }

    private function room(): bool
    {
        $free = function_exists('disk_free_space') ? @disk_free_space($this->app->varDir) : false;   // some hosts block it
        $sizes = (new Backup($this->app))->sizes();
        return $free === false || $free > array_sum(array_intersect_key($sizes, array_flip(Backup::defaultParts()))) * 1.05 + self::SPARE;
    }

    private function after(string ...$steps): void
    {
        foreach ($steps as $s) {
            if (!isset($this->state['steps'][$s])) {
                throw new LouException('The step {step} comes first.', [], ['step' => $s]);
            }
        }
    }

    /** Who did it, in the activity log and as the rebuild's author. */
    private function by(): string
    {
        return 'Lou Central';
    }

    private function save(): void
    {
        Fs::writeJson($this->file, $this->state);
    }

    /** A step isn't left half done when Central stops waiting, and gets more time where the host allows it. */
    private static function keepGoing(): void
    {
        if (function_exists('ignore_user_abort')) {
            ignore_user_abort(true);
        }
        $max = (int) ini_get('max_execution_time');
        if ($max > 0 && $max < 300 && function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
    }
}
