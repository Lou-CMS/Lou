<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

use Lou\Admin\Users;
use Lou\Backup\Backup;
use Lou\Http\Response;
use Lou\LouException;
use Lou\Plugin\AdminContext;

/** Backups → Scheduled backups (admins): the schedule, the state, and the places copies go to. */
final class AdminPages
{
    /** Seconds after which a cron job that ran before counts as stopped. */
    private const CRON_LATE = 2 * 86400;

    private readonly Config $config;

    /** For tests: an Http that answers without a network. */
    public static ?Http $http = null;

    public function __construct(private readonly AdminContext $a)
    {
        $this->config = new Config($a->plugin);
    }

    // ------------------------------------------------------------------ the schedule

    public function rGetScheduledBackups(): Response
    {
        $app = $this->a->app();
        $state = new State($this->config->dir());
        $now = $this->a->time();
        $settings = $this->a->plugin->settings();
        $schedule = isset($settings['schedule']) ? $this->config->schedule() : new Schedule(zone: $this->zone());
        $sizes = (new Backup($app))->sizes();
        $cron = (int) ($state->data['cron'] ?? 0);
        $places = [];
        foreach ($this->config->places() as $id => $p) {
            $id = (string) $id;   // PHP turns an id of digits only into a number as an array key
            $copies = array_values($state->copiesOf($id));
            $sent = array_values(array_filter($copies, static fn (array $c): bool => $c['status'] === 'sent'));
            $latest = $copies[0] ?? null;
            $places[$id] = ['place' => $p, 'ready' => Places::ready($p, $this->config), 'sent' => count($sent), 'last' => $sent[0] ?? null,
                'waiting' => $latest !== null && in_array($latest['status'], ['waiting', 'sending'], true),
                'error' => $latest !== null && isset($latest['error']) && !($latest['status'] === 'sending' && $latest['next'] > $now) ? $this->a->tr($latest['error'], $latest['vars'] ?? []) : null];
        }
        $last = $state->data['last'] ?? null;
        return $this->a->page($this->a->tr('Scheduled backups'), 'scheduled-backups', [
            'on'        => $this->config->on(),
            'schedule'  => $schedule,
            'next'      => $this->config->on() ? $schedule->next($now) : null,
            'missed'    => (new Runner($this->a->plugin, $now))->missed($state),
            'last'      => $last,
            'lastError' => isset($last['error']) ? $this->a->tr($last['error'], $last['vars'] ?? []) : null,
            'here'      => is_string($last['file'] ?? null) && Backup::validName($last['file']) && is_file((new Backup($app))->backupDir() . '/' . $last['file']),
            'sizes'     => $sizes,
            'chosen'    => $this->config->parts(),
            'keep'      => $this->config->keep(),
            'encrypted' => $this->config->password() !== null,
            'places'    => $places,
            'zones'     => \DateTimeZone::listIdentifiers(),
            'cron'      => $cron > 0 && $now - $cron < self::CRON_LATE ? $cron : null,
            'byItself'  => method_exists(Response::class, 'canFinish') && Response::canFinish(),
            'command'   => '*/15 * * * * php ' . escapeshellarg($app->root . '/lou') . ' scheduled-backups run',
            'desktop'   => $app->isDesktop(),
        ]);
    }

    public function rPostScheduledBackups(): Response
    {
        $in = $this->a->req->input(...);
        $on = $in('on') === '1';
        $schedule = Schedule::fromArray(['every' => $in('every'), 'time' => $in('time'), 'weekday' => $in('weekday'), 'day' => $in('day'), 'zone' => $in('zone')]);
        $parts = Backup::parts(array_values(array_intersect($this->a->req->inputs('parts'), Backup::PARTS)));
        if ($parts === []) {
            throw new LouException($this->a->tr('Choose at least one thing to include.'));
        }
        if ($in('encrypt') !== '1') {
            $this->config->savePassword(null);
        } elseif ($in('password') !== '') {
            if (mb_strlen($in('password')) < 10) {
                throw new LouException($this->a->tr('Passwords must be at least 10 characters'));
            }
            $this->config->savePassword($in('password'));
        } elseif ($this->config->password() === null) {
            throw new LouException($this->a->tr('Type the password to encrypt backups with.'));
        }
        $new = !$this->config->on() || $this->config->schedule()->toArray() !== $schedule->toArray();
        $this->config->save(['on' => $on, 'schedule' => $schedule->toArray(), 'parts' => $parts, 'keep' => max(1, min(1000, (int) $in('keep')))]
            + ($new ? ['since' => $this->a->time()] : []));
        $this->a->db->audit('admin', 'scheduled-backups', $on ? "every $schedule->every $schedule->time $schedule->zone" : 'off', $this->a->user());
        return $this->a->done('scheduled-backups', $on ? $this->a->tr('Saved. Backups are made on schedule from now on.') : $this->a->tr('Saved.'));
    }

    /** Back up now. The backup is made at once; its copies go out after the page, where the server can do that. */
    public function rPostScheduledBackupsRun(): Response
    {
        Plugin::allowTime();
        $later = method_exists(Response::class, 'canFinish') && Response::canFinish();
        $file = (new Runner($this->a->plugin, $this->a->time()))->run(true, !$later);
        $this->a->db->audit('admin', 'backup', basename((string) $file) . ' (scheduled-backups)', $this->a->user());
        $ready = array_filter($this->config->places(), fn (array $p): bool => Places::ready($p, $this->config));
        return $this->a->done('scheduled-backups', $later && $ready
            ? $this->a->tr('Backup created: {file}. Its copies are being sent, reload the page in a minute to see how it went.', ['file' => basename((string) $file)])
            : $this->a->tr('Backup created: {file}.', ['file' => basename((string) $file)]));
    }

    // ------------------------------------------------------------------ the places

    public function rGetBackupPlace(): Response
    {
        $id = $this->a->req->query['id'] ?? '';
        if (is_string($id) && $id !== '') {
            return $this->form($this->place($id));
        }
        $type = $this->a->req->query['type'] ?? '';
        if (!is_string($type) || !isset(Places::NAMES[$type])) {
            return $this->a->page($this->a->tr('Add a place'), 'backup-place-new', ['types' => Places::NAMES]);
        }
        return $this->form(['type' => $type, 'keep' => 7]);
    }

    public function rPostBackupPlace(): Response
    {
        $id = $this->a->req->input('id');
        $old = $id !== '' ? $this->place($id) : [];
        $type = $old['type'] ?? $this->a->req->input('type');
        if (!isset(Places::NAMES[$type])) {
            throw new LouException($this->a->tr('Unknown kind of place'));
        }
        $r = Places::fromInput($type, $old, $id !== '' ? $this->config->secrets($id) : [], $this->a->req->input(...), (string) $this->a->app()->config['name']);
        if ($r['errors']) {
            return $this->form(($id === '' ? ['id' => ''] : []) + $r['place'], array_map($this->fieldError(...), $r['errors']), 422);
        }
        $this->config->saveSecrets($r['place']['id'], $r['secrets']);
        $this->config->savePlace($r['place']);
        $this->a->db->audit('admin', 'backup-place', $r['place']['type'] . ' ' . Places::where($r['place']), $this->a->user());
        return in_array($type, Places::SIGN_IN, true) && !Places::ready($r['place'], $this->config)
            ? $this->a->doneAt('r=backup-place&id=' . $r['place']['id'] . '&connect=1', $this->a->tr('Saved. Now connect it.'))
            : $this->check($r['place']);
    }

    public function rPostBackupPlaceTest(): Response
    {
        return $this->check($this->place($this->a->req->input('id')));
    }

    /** "Yes, this is my server": keeps the key it showed. The next connection compares it again. */
    public function rPostBackupPlaceTrust(): Response
    {
        $place = $this->place($this->a->req->input('id'));
        $key = $this->a->req->input('key');
        if (!in_array($place['type'], ['sftp', 'ftp'], true) || !preg_match('#^(SHA256:|sha256//)[A-Za-z0-9+/=]{40,50}$#', $key)) {
            throw new LouException($this->a->tr('Unknown kind of place'));
        }
        $place['server_key'] = $key;
        $this->config->savePlace($place);
        $this->a->db->audit('admin', 'backup-place-trust', Places::where($place) . " $key", $this->a->user());
        return $this->check($place);
    }

    /** Dropbox: the pasted code. Google Drive: get a code to type at Google, then ask whether it was typed. */
    public function rPostBackupPlaceConnect(): Response
    {
        $place = $this->place($this->a->req->input('id'));
        $id = (string) $place['id'];
        $secrets = $this->config->secrets($id);
        $http = self::$http ?? new CurlHttp();
        $again = "r=backup-place&id=$id&connect=1";
        if ($place['type'] === 'dropbox') {
            $code = trim($this->a->req->input('code'));
            if ($code === '' || !isset($secrets['verifier'])) {
                return $this->a->doneAt($again, $this->a->tr('Paste the code that Dropbox shows.'));
            }
            $secrets['refresh_token'] = DropboxDestination::connect($http, (string) $place['app_key'], (string) $secrets['verifier'], $code);
            unset($secrets['verifier']);
        } elseif ($place['type'] === 'drive') {
            if (!is_array($secrets['device'] ?? null) || $this->a->req->input('step') === 'start') {
                $this->config->saveSecrets($id, ['device' => DriveDestination::start($http, (string) $place['client_id'])] + $secrets);
                return $this->a->doneAt($again, $this->a->tr('Type the code below on the Google page.'));
            }
            try {
                $token = DriveDestination::connect($http, (string) $place['client_id'], (string) ($secrets['client_secret'] ?? ''), (string) $secrets['device']['device_code']);
            } catch (SendError $e) {
                unset($secrets['device']);
                $this->config->saveSecrets($id, $secrets);
                throw $e;
            }
            if ($token === null) {
                return $this->a->doneAt($again, $this->a->tr('Google is still waiting. Type the code on its page and allow access, then click again.'));
            }
            unset($secrets['device']);
            $secrets['refresh_token'] = $token;
        } else {
            throw new LouException($this->a->tr('Unknown kind of place'));
        }
        $this->config->saveSecrets($id, $secrets);
        $this->a->db->audit('admin', 'backup-place-connect', Places::where($place), $this->a->user());
        return $this->check($place);
    }

    public function rPostBackupPlaceRemove(): Response
    {
        $place = $this->place($this->a->req->input('id'));
        $this->config->removePlace((string) $place['id']);
        $this->a->db->audit('admin', 'backup-place-remove', Places::where($place), $this->a->user());
        return $this->a->done('scheduled-backups', $this->a->tr('{name} was removed. The copies already there were not deleted.', ['name' => (string) $place['name']]));
    }

    /** @return array<string, mixed> */
    private function place(string $id): array
    {
        return $this->config->places()[$id] ?? throw new LouException($this->a->tr('This place was removed.'));
    }

    /** Sends and deletes a small file, then says how it went. A server that isn't known yet is asked about first. */
    private function check(array $place): Response
    {
        try {
            Places::test(Places::open($place, $this->config, self::$http), $this->config->dir());
        } catch (UnknownServer $e) {
            return $this->form($place, [], 200, $e);
        } catch (LouException $e) {
            return $this->form($place, [$this->a->tr('Saved, but the test failed.') . ' ' . $this->a->tr($e->text, $e->vars)], 422);
        }
        return $this->a->done('scheduled-backups', $this->a->tr('{name} works: a small test file was sent there and deleted again.', ['name' => (string) $place['name']]));
    }

    /**
     * @param array<string, mixed> $place
     * @param list<string> $errors
     */
    private function form(array $place, array $errors = [], int $status = 200, ?UnknownServer $unknown = null): Response
    {
        $id = (string) ($place['id'] ?? '');
        $secrets = $id !== '' ? $this->config->secrets($id) : [];
        $connect = null;
        if ($id !== '' && in_array($place['type'], Places::SIGN_IN, true)) {
            $connected = Places::ready($place, $this->config);
            $connect = ['connected' => $connected, 'open' => !$connected || ($this->a->req->query['connect'] ?? '') === '1'];
            if ($connect['open'] && $place['type'] === 'dropbox') {
                if (!isset($secrets['verifier'])) {
                    $secrets['verifier'] = DropboxDestination::verifier();
                    $this->config->saveSecrets($id, $secrets);
                }
                $connect['url'] = DropboxDestination::authorizeUrl((string) $place['app_key'], (string) $secrets['verifier']);
            }
            if ($place['type'] === 'drive' && is_array($secrets['device'] ?? null) && $secrets['device']['until'] > $this->a->time()) {
                $connect += ['url' => $secrets['device']['url'], 'code' => $secrets['device']['user_code']];
            }
        }
        return $this->a->page($id !== '' ? (string) $place['name'] : $this->a->tr('Add a place'), 'backup-place', [
            'place'   => $place,
            'errors'  => $errors,
            'saved'   => array_map(static fn (mixed $v): bool => $v !== '', $secrets),
            'unknown' => $unknown,
            'changed' => $unknown !== null && ($place['server_key'] ?? '') !== '',
            'connect' => $connect,
            'encrypted' => $this->config->password() !== null,
        ], $status);
    }

    private function fieldError(string $field): string
    {
        return match ($field) {
            'host'        => $this->a->tr('Enter the server’s name, such as backup.example.com, without a protocol or folder.'),
            'port'        => $this->a->tr('The port is a number from 1 to 65535.'),
            'folder'      => $this->a->tr('Write the folder with / between names, for example /backups/site.'),
            'endpoint'    => $this->a->tr('Enter the storage’s https:// address without the bucket’s name.'),
            'url'         => $this->a->tr('Enter the folder’s full https:// address.'),
            'bucket'      => $this->a->tr('Enter the bucket’s name (letters, digits, dots and hyphens).'),
            'region'      => $this->a->tr('Enter the region, such as eu-central-1, or auto.'),
            'user'        => $this->a->tr('Enter the user name.'),
            'key_id'      => $this->a->tr('Enter the access key ID.'),
            'app_key'     => $this->a->tr('Enter the app key.'),
            'client_id'   => $this->a->tr('Enter the client ID.'),
            'private_key' => $this->a->tr('The private key could not be read, or its passphrase is wrong.'),
            default       => $this->a->tr('Enter the password or secret key.'),
        };
    }

    // ------------------------------------------------------------------ elsewhere in the admin

    /** Dashboard → Needs a look: a backup that failed or is late, and copies that don't arrive. @return array<string, list<string>> */
    public static function dashboard(AdminContext $a): array
    {
        $config = new Config($a->plugin);
        $state = new State($config->dir());
        $missed = (new Runner($a->plugin, $a->time()))->missed($state);
        $names = [];
        foreach ($config->places() as $id => $p) {
            $latest = array_values($state->copiesOf((string) $id))[0] ?? null;
            if ($latest !== null && ($latest['status'] === 'failed' || ($latest['status'] === 'waiting' && $latest['tries'] > 1))) {
                $names[] = (string) $p['name'];
            }
        }
        $failed = isset($state->data['last']['error']) && $config->on();
        // a few hours of patience: the next admin page or cron run usually makes it
        $late = !$failed && $missed !== null && $a->time() - $missed > 6 * 3600;
        return $failed || $late || $names ? ['attention' => [$a->render('_attention', ['failed' => $failed, 'late' => $late, 'names' => $names])]] : [];
    }

    /** The time zone offered first: the person's own (Profile), else the server's. */
    private function zone(): string
    {
        $me = (new Users($this->a->app()->varDir . '/users.json'))->get((string) $this->a->user());
        $zone = (string) ($me['prefs']['timezone'] ?? '');
        return in_array($zone, \DateTimeZone::listIdentifiers(), true) ? $zone : date_default_timezone_get();
    }
}
