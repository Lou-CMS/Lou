<?php

declare(strict_types=1);

use Lou\Admin\AdminApp;
use Lou\Admin\Endpoint;
use Lou\App;
use Lou\Backup\Backup;
use Lou\LouException;
use Lou\Plugin\Context;
use Lou\Plugin\Manifest;
use Lou\Plugin\Plugins;
use Lou\Plugin\ScheduledBackups\AdminPages;
use Lou\Plugin\ScheduledBackups\Config;
use Lou\Plugin\ScheduledBackups\CurlHttp;
use Lou\Plugin\ScheduledBackups\Destination;
use Lou\Plugin\ScheduledBackups\DriveDestination;
use Lou\Plugin\ScheduledBackups\DropboxDestination;
use Lou\Plugin\ScheduledBackups\Http;
use Lou\Plugin\ScheduledBackups\Places;
use Lou\Plugin\ScheduledBackups\Runner;
use Lou\Plugin\ScheduledBackups\S3Destination;
use Lou\Plugin\ScheduledBackups\Schedule;
use Lou\Plugin\ScheduledBackups\SendError;
use Lou\Plugin\ScheduledBackups\State;
use Lou\Plugin\ScheduledBackups\WebdavDestination;
use Lou\Settings;

/** Turns the plugin on. */
function sb_enable(App $app): Context
{
    Plugins::of($app);
    Plugins::installSeed($app, 'scheduled-backups');
    Settings::update($app, static function (array $s): array {
        $s['plugins']['scheduled-backups']['enabled'] = true;
        return $s;
    });
    Plugins::forget($app);
    return Plugins::of($app)->context('scheduled-backups') ?? throw new RuntimeException('not loaded: ' . implode(', ', Plugins::of($app)->problems()));
}

/** Answers from a list, and remembers what was asked. */
final class SbHttp implements Http
{
    /** @var list<array{string, string, array<string, string>, string}> */
    public array $asked = [];

    /** @param list<array{0: int, 1?: array<string, mixed>|string, 2?: array<string, string>}> $answers */
    public function __construct(public array $answers)
    {
    }

    public function request(string $method, string $url, array $headers = [], mixed $body = null, ?string $user = null, ?string $password = null): array
    {
        $this->asked[] = [$method, $url, $headers, is_resource($body) ? (string) stream_get_contents($body) : (string) $body];
        $a = array_shift($this->answers) ?? throw new RuntimeException("Unexpected request: $method $url");
        return ['status' => $a[0], 'headers' => $a[2] ?? [], 'body' => is_array($a[1] ?? '') ? (string) json_encode($a[1]) : (string) ($a[1] ?? '')];
    }
}

/** A place in memory, which can be told to fail. */
final class SbPlace implements Destination
{
    /** @var array<string, int> */
    public array $files = [];
    public bool $down = false;

    public function send(string $file, string $name): string
    {
        if ($this->down) {
            throw new SendError('Cannot reach {host} on port {port}.', [], ['host' => 'nas.example.com', 'port' => 22]);
        }
        $this->files["ref:$name"] = (int) filesize($file);
        return "ref:$name";
    }

    public function delete(string $ref): void
    {
        unset($this->files[$ref]);
    }
}

/** @return list<string> the scheduled backups on this server */
function sb_files(App $app): array
{
    return array_map('basename', glob($app->varDir . '/backups/scheduled-*.zip') ?: []);
}

function sb_at(string $when, string $zone = 'Europe/Budapest'): int
{
    return (new DateTimeImmutable($when, new DateTimeZone($zone)))->getTimestamp();
}

test('scheduled backups: planned times, also when the clocks change and in short months', function () {
    $day = new Schedule('day', '03:00', zone: 'Europe/Budapest');
    check($day->last(sb_at('2026-12-31 02:59')) === sb_at('2026-12-30 03:00'), 'before the time: yesterday');
    check($day->last(sb_at('2026-12-31 03:00')) === sb_at('2026-12-31 03:00'), 'at the time: now');
    check($day->next(sb_at('2026-12-31 03:00')) === sb_at('2027-01-01 03:00'), 'next: tomorrow');
    $week = new Schedule('week', '22:30', weekday: 7, zone: 'Europe/Budapest');
    check($week->last(sb_at('2026-12-31 12:00')) === sb_at('2026-12-27 22:30') && $week->next(sb_at('2026-12-31 12:00')) === sb_at('2027-01-03 22:30'), 'Sundays');
    $month = new Schedule('month', '03:00', day: 28, zone: 'Europe/Budapest');
    check($month->last(sb_at('2027-03-01 12:00')) === sb_at('2027-02-28 03:00') && $month->next(sb_at('2027-02-28 03:00')) === sb_at('2027-03-28 03:00'), 'the 28th');
    // 28 March 2027: 02:00 → 03:00, so there is no 02:30; the nights after it are at 02:30 again
    $gap = new Schedule('day', '02:30', zone: 'Europe/Budapest');
    $n = $gap->next(sb_at('2027-03-27 12:00'));
    check((new DateTimeImmutable("@$n"))->setTimezone(new DateTimeZone('Europe/Budapest'))->format('Y-m-d') === '2027-03-28', 'still one that night');
    check($gap->next($n) === sb_at('2027-03-29 02:30') && $gap->last(sb_at('2027-03-29 12:00')) === sb_at('2027-03-29 02:30'), 'and the usual time after');
    $s = Schedule::fromArray(['every' => 'minute', 'time' => '25:00', 'weekday' => 9, 'day' => 31, 'zone' => 'Mars/Base']);
    check($s->toArray() === ['every' => 'day', 'time' => '03:00', 'weekday' => 7, 'day' => 28, 'zone' => 'UTC'], 'nonsense falls back');
});

test('scheduled backups: one backup per planned time, the newest few kept, other backups left alone', function () {
    $app = new App(install());
    $c = sb_enable($app);
    $t0 = sb_at('2026-12-01 12:00');
    (new Config($c))->save(['on' => true, 'since' => $t0, 'schedule' => (new Schedule('day', '03:00', zone: 'Europe/Budapest'))->toArray(), 'keep' => 2, 'parts' => ['content', 'database']]);
    $own = (new Backup($app))->create();
    check(!(new Runner($c, $t0 + 60))->hasWork(), 'turning it on makes no backup for the night before');
    foreach ([2, 3, 4] as $d) {
        $r = new Runner($c, sb_at("2026-12-0$d 03:05"));
        check($r->hasWork() && is_file((string) $r->run()), "made on day $d");
        check(!$r->hasWork() && $r->run() === null, 'once');
    }
    $files = sb_files($app);
    check(count($files) === 2 && str_contains($files[0], '-20261203-020500-') && str_contains($files[1], '-20261204-020500-'), implode(' ', $files));
    check(is_file($own), 'a backup made by hand stays');
    check(Backup::partsOf((array) Backup::manifest($app->varDir . '/backups/' . $files[1])) === ['content', 'database'], 'the chosen parts');
    (new Backup($app))->create(null, null, 1);
    check(count(sb_files($app)) === 2, 'and a publish doesn\'t clean up scheduled ones');
    (new Config($c))->save(['on' => false]);
    check(!(new Runner($c, sb_at('2026-12-09 12:00')))->hasWork(), 'nothing while it is off');
    check(is_file((string) (new Runner($c, sb_at('2026-12-09 12:00')))->run(true)), 'except Back up now');
});

test('scheduled backups: a failed backup is noted, tried again later, and never twice at once', function () {
    $app = new App(install());
    $c = sb_enable($app);
    $now = sb_at('2026-12-02 03:05');
    (new Config($c))->save(['on' => true, 'since' => $now - 86400, 'schedule' => (new Schedule(zone: 'Europe/Budapest'))->toArray()]);
    file_put_contents($app->varDir . '/backups', 'in the way');
    set_error_handler(static fn (): bool => true);   // the folder can't be made: PHP warns, Lou throws
    try {
        $r = new Runner($c, $now);
        check($r->run() === null && !$r->hasWork(), 'not made, and not tried again at once');
    } finally {
        restore_error_handler();
    }
    $s = new State((new Config($c))->dir());
    check(isset($s->data['last']['error']) && $s->data['tries'] === 1, 'noted');
    contains(implode('', array_map('file_get_contents', glob($app->varDir . '/logs/*') ?: [])), 'backup-failed');
    unlink($app->varDir . '/backups');
    check((new Runner($c, $now + 700))->run() !== null, 'made ten minutes later');
    check(!isset((new State((new Config($c))->dir()))->data['last']['error']), 'and the error is gone');
    State::locked((new Config($c))->dir(), static function () use ($c, $now): void {
        try {
            (new Runner($c, $now + 800))->run(true);
            check(false, 'a second round must not start');
        } catch (LouException $e) {
            contains($e->getMessage(), 'already being made');
        }
    });
});

test('scheduled backups: copies are sent, retried, pruned by what was sent, and given up in the end', function () {
    $app = new App(install());
    $c = sb_enable($app);
    $config = new Config($c);
    $t = sb_at('2026-12-02 03:05');
    $config->save(['on' => true, 'since' => $t - 86400, 'schedule' => (new Schedule(zone: 'Europe/Budapest'))->toArray(), 'keep' => 1, 'parts' => ['content']]);
    $config->savePlace(['id' => 'aaaaaaaa', 'type' => 'sftp', 'name' => 'NAS', 'keep' => 2, 'host' => 'nas.example.com', 'user' => 'me']);
    $config->savePlace(['id' => 'bbbbbbbb', 'type' => 'dropbox', 'name' => 'Dropbox', 'keep' => 2, 'app_key' => 'k']);   // not connected yet
    $place = new SbPlace();
    $place->files['holiday.jpg'] = 1;
    $run = static fn (int $at): ?string => (new Runner($c, $at, static fn (array $p): Destination => $place))->run();
    foreach ([0, 1, 2] as $d) {
        $run($t + $d * 86400);
    }
    check(count($place->files) === 3 && isset($place->files['holiday.jpg']), 'the two newest copies, and nobody else\'s file touched');
    check((new State($config->dir()))->copiesOf('bbbbbbbb') === [], 'nothing waits for a place that isn\'t connected');

    // the place goes down for good: 5 tries, then given up; the backup stays here until then
    $place->down = true;
    $down = $t + 3 * 86400;
    $run($down);
    $copy = array_values((new State($config->dir()))->copiesOf('aaaaaaaa'))[0];
    check($copy['status'] === 'waiting' && $copy['tries'] === 1 && $copy['vars']['host'] === 'nas.example.com', 'waiting, with the reason');
    check(!(new Runner($c, $down + 60))->hasWork() && (new Runner($c, $down + 601))->hasWork(), 'tried again after ten minutes');
    foreach ([700, 700 + 3700, 700 + 3700 + 10900, 700 + 3700 + 10900 + 21700] as $later) {
        $run($down + $later);
    }
    $copy = array_values((new State($config->dir()))->copiesOf('aaaaaaaa'))[0];
    check($copy['status'] === 'failed' && $copy['tries'] === 5, 'given up');
    contains(implode('', array_map('file_get_contents', glob($app->varDir . '/logs/*') ?: [])), 'backup-not-sent');

    $place->down = false;
    $run($t + 4 * 86400);
    $copies = array_column((new State($config->dir()))->copiesOf('aaaaaaaa'), 'status');
    check($copies === ['sent', 'sent'] && count($place->files) === 3, 'the next one arrives and the failure is forgotten: ' . implode(',', $copies));

    // a run the server cut off in the middle of an upload
    State::locked($config->dir(), static function (State $s) use ($app, $t): void {
        $f = sb_files($app)[0];
        $s->data['copies']["aaaaaaaa|$f"] = ['place' => 'aaaaaaaa', 'file' => $f, 'size' => 1, 'made' => $t + 5 * 86400, 'status' => 'sending', 'tries' => 1, 'next' => $t + 5 * 86400];
        $s->save();
    });
    $config->save(['on' => false]);
    $run($t + 5 * 86400 + 10);
    check(array_values((new State($config->dir()))->copiesOf('aaaaaaaa'))[0]['status'] === 'sent', 'goes on in the next round');

    $config->removePlace('aaaaaaaa');
    $files = $place->files;
    $run($t + 6 * 86400);
    check((new State($config->dir()))->copiesOf('aaaaaaaa') === [] && $place->files === $files, 'a removed place is forgotten, its copies stay');
});

test('scheduled backups: S3 requests are signed like Amazon\'s own library does', function () {
    $f = tempnam(sys_get_temp_dir(), 'lou');
    file_put_contents($f, 'hello');
    $http = new SbHttp([[200], [204], [403, '<Error><Code>SignatureDoesNotMatch</Code></Error>']]);
    $s3 = new S3Destination($http, 'https://s3.eu-central-1.amazonaws.com', 'eu-central-1', 'my-bucket', 'my site', 'AKIDEXAMPLE', 'secretexample', gmmktime(3, 0, 0, 12, 31, 2026));
    check($s3->send($f, 'scheduled-a.zip') === 'my site/scheduled-a.zip', 'the object\'s key');
    [$method, $url, $headers, $body] = $http->asked[0];
    check($method === 'PUT' && $url === 'https://s3.eu-central-1.amazonaws.com/my-bucket/my%20site/scheduled-a.zip' && $body === 'hello', "$method $url");
    // computed with botocore for the same request
    contains($headers['Authorization'], 'Signature=ead612eac603c3be8c22661df25b1daf031ba2e3d292f09ed5ea48c0b6726141');
    $s3->delete('my site/scheduled-a.zip');
    check($http->asked[1][0] === 'DELETE' && $http->asked[1][3] === '', 'deleted');
    try {
        $s3->send($f, 'x.zip');
        check(false, 'must fail');
    } catch (SendError $e) {
        contains($e->getMessage(), 'secret key is wrong');
        check(!str_contains($e->getMessage(), 'secretexample'), 'no secret in the message');
    }
    unlink($f);
});

test('scheduled backups: WebDAV makes a missing folder, Dropbox and Drive send in parts', function () {
    $f = tempnam(sys_get_temp_dir(), 'lou');
    $h = fopen($f, 'wb');
    ftruncate($h, 9 * 1048576);   // a bit more than one part
    fclose($h);

    $http = new SbHttp([[409], [201], [201], [404]]);
    $dav = new WebdavDestination($http, 'https://cloud.example.com/dav/backups', 'me', 'pw');
    check($dav->send($f, 'a.zip') === 'a.zip' && array_column($http->asked, 0) === ['PUT', 'MKCOL', 'PUT'], 'folder made on the way');
    $dav->delete('a.zip');   // gone already: fine

    $http = new SbHttp([[200, ['access_token' => 't']], [200, ['session_id' => 's']], [200, 'null'], [200, 'null'], [200, ['id' => 'id:1']], [409, ['error_summary' => 'path_lookup/not_found/..']]]);
    $d = new DropboxDestination($http, 'key', 'refresh', 'my-site');
    check($d->send($f, 'a.zip') === 'id:1', 'the file\'s id');
    check(json_decode($http->asked[3][2]['Dropbox-API-Arg'], true)['cursor']['offset'] === 8 * 1048576, 'the second part starts where the first ended');
    $finish = json_decode($http->asked[4][2]['Dropbox-API-Arg'], true);
    check($finish['cursor']['offset'] === 9 * 1048576 && $finish['commit']['path'] === '/my-site/a.zip', 'finished');
    $d->delete('id:1');

    $folder = '';
    $http = new SbHttp([[200, ['access_token' => 't']], [404, ['error' => ['errors' => [['reason' => 'notFound']]]]], [200, ['id' => 'new']],
        [200, '', ['location' => 'https://www.googleapis.com/upload/x']], [308], [200, ['id' => 'file1']], [204]]);
    $g = new DriveDestination($http, 'id', 'secret', 'refresh', 'old', 'Lou backups: My site', static function (string $id) use (&$folder): void {
        $folder = $id;
    });
    check($g->send($f, 'a.zip') === 'file1' && $folder === 'new', 'a deleted folder is made again');
    check($http->asked[5][2]['Content-Range'] === 'bytes 8388608-9437183/9437184', $http->asked[5][2]['Content-Range']);
    $g->delete('file1');

    $http = new SbHttp([[200, ['access_token' => 't']], [200, '', ['location' => 'https://evil.example.com/x']]]);
    try {
        (new DriveDestination($http, 'id', 'secret', 'refresh', 'old', 'x', static fn () => null))->send($f, 'a.zip');
        check(false, 'must not follow');
    } catch (SendError) {
    }
    unlink($f);
    check(CurlHttp::allowed('https://a.example') && CurlHttp::allowed('http://127.0.0.1:9000') && !CurlHttp::allowed('http://a.example')
        && !CurlHttp::allowed('ftp://a.example') && !CurlHttp::allowed('https://me:pw@a.example'), 'encrypted addresses only');
});

test('scheduled backups: a place\'s fields are checked, and another server never gets the saved password', function () {
    $in = static fn (array $a): Closure => static fn (string $k): string => (string) ($a[$k] ?? '');
    $ok = ['host' => 'ftp.example.com', 'user' => 'me', 'password' => 'pw', 'folder' => 'a//b/', 'keep' => '3'];
    $r = Places::fromInput('ftp', [], [], $in($ok), 'Example');
    check($r['errors'] === [] && $r['place']['port'] === 21 && $r['place']['folder'] === 'a/b' && $r['secrets'] === ['password' => 'pw'], 'fine');
    foreach ([['host', 'ftp://x'], ['host', 'a.example/x'], ['port', '70000'], ['folder', '../x'], ['folder', "a\nDELE x"], ['user', '']] as [$k, $bad]) {
        check(Places::fromInput('ftp', [], [], $in([$k => $bad] + $ok), 'Example')['errors'] === [$k], "$k: $bad");
    }
    check(Places::fromInput('ftp', [], [], $in(['password' => ''] + $ok), 'Example')['errors'] === [''], 'a password is needed');
    $old = ['server_key' => 'sha256//x'] + $r['place'];
    $same = Places::fromInput('ftp', $old, $r['secrets'], $in(['password' => '', 'folder' => '/c'] + $ok), 'Example');
    check($same['errors'] === [] && $same['secrets'] === ['password' => 'pw'] && $same['place']['server_key'] === 'sha256//x' && $same['place']['id'] === $old['id'], 'an empty field keeps the password');
    $other = Places::fromInput('ftp', $old, $r['secrets'], $in(['password' => '', 'host' => 'evil.example.net'] + $ok), 'Example');
    check($other['errors'] === [''] && $other['secrets'] === [] && !isset($other['place']['server_key']), 'another server: type it again');
    $s3 = Places::fromInput('s3', [], [], $in(['endpoint' => 's3.example.com', 'bucket' => 'b-1', 'key_id' => 'AK', 'secret_key' => 's']), 'Example');
    check($s3['errors'] === [] && $s3['place']['endpoint'] === 'https://s3.example.com' && $s3['place']['region'] === 'auto', implode(',', $s3['errors']));
    check(Places::fromInput('s3', [], [], $in(['endpoint' => 'http://s3.example.com/b', 'bucket' => 'a/b', 'key_id' => 'AK', 'secret_key' => 's']), 'Example')['errors'] === ['endpoint', 'bucket'], 'bad address and bucket');
    check(Places::fromInput('sftp', [], [], $in(['host' => 'a.example', 'user' => 'me', 'private_key' => 'nonsense']), 'Example')['errors'] === ['private_key'], 'an unreadable key');
});

test('scheduled backups: the admin pages save the schedule and places, keep secrets to themselves, and are for admins', function () {
    [$admin, , $app, $db] = admin_setup();
    sb_enable($app);
    $html = ['headers' => ['accept' => 'text/html']];
    $page = $admin->handle(admin_req('GET', 'scheduled-backups', [], $html));
    check($page->status === 200, "status $page->status");
    contains($page->body, 'Backups are only on this server so far');
    contains($page->body, 'scheduled-backups run');
    check(preg_match('#r=backup-cleanup".*?r=scheduled-backups"#s', $page->body) === 1, 'in the menu, under Backups');

    $post = ['on' => '1', 'every' => 'week', 'weekday' => '5', 'time' => '04:30', 'zone' => 'Europe/Budapest', 'keep' => '3', 'parts' => ['content', 'design'], 'encrypt' => '1', 'password' => 'long enough pw'];
    $r = $admin->handle(admin_req('POST', 'scheduled-backups', $post, $html));
    check($r->status === 303, "status $r->status");
    $s = Settings::read($app)['plugins']['scheduled-backups']['settings'];
    check($s['on'] === true && $s['schedule'] === ['every' => 'week', 'time' => '04:30', 'weekday' => 5, 'day' => 1, 'zone' => 'Europe/Budapest'] && $s['keep'] === 3 && $s['parts'] === ['content', 'design'], json_encode($s));
    $secrets = $app->varDir . '/plugins/scheduled-backups/secrets.json';
    check(str_contains((string) file_get_contents($secrets), 'long enough pw') && (fileperms($secrets) & 0777) === 0600, 'the password is in its own file, for the owner only');
    check(!str_contains((string) json_encode(Settings::read($app)), 'long enough pw'), 'and not in the settings');
    $since = $s['since'];
    $admin->handle(admin_req('POST', 'scheduled-backups', ['password' => '', 'keep' => '4'] + $post, $html));
    $s = Settings::read($app)['plugins']['scheduled-backups']['settings'];
    check($s['since'] === $since && $s['keep'] === 4 && str_contains((string) file_get_contents($secrets), 'long enough pw'), 'an empty field keeps the password');

    $r = $admin->handle(admin_req('POST', 'scheduled-backups-run', [], $html));
    check($r->status === 303 && count(sb_files($app)) === 1, 'Back up now');
    $m = (array) Backup::manifest($app->varDir . '/backups/' . sb_files($app)[0]);
    check($m['encrypted'] === true, 'encrypted');
    contains($admin->handle(admin_req('GET', 'backups', [], $html))->body, '>scheduled</span>');

    // a place whose server can't be reached is saved, and says so
    foreach (array_keys(Places::NAMES) as $type) {
        $p = $admin->handle(admin_req('GET', 'backup-place', [], $html + ['query' => ['type' => $type]]));
        check($p->status === 200 && str_contains($p->body, 'name="keep"'), $type);
    }
    contains($admin->handle(admin_req('GET', 'backup-place', [], $html))->body, 'type=webdav');
    AdminPages::$http = new SbHttp([[401]]);
    $r = $admin->handle(admin_req('POST', 'backup-place', ['type' => 'webdav', 'url' => 'https://cloud.example.com/dav/x', 'user' => 'me', 'password' => 'dav-secret', 'keep' => '7', 'name' => '<b>Cloud</b>'], $html));
    check($r->status === 422, "status $r->status");
    contains($r->body, 'Saved, but the test failed. The server refused the user name or password.');
    check(!str_contains($r->body, 'dav-secret') && !str_contains($r->body, '<b>Cloud'), 'the password is never shown, the name is escaped');
    $id = Settings::read($app)['plugins']['scheduled-backups']['settings']['places'][0]['id'];
    AdminPages::$http = new SbHttp([[201], [204]]);
    check($admin->handle(admin_req('POST', 'backup-place-test', ['id' => $id], $html))->status === 303, 'works now');
    $list = $admin->handle(admin_req('GET', 'scheduled-backups', [], $html))->body;
    contains($list, 'Waiting for the next backup');
    contains($list, '<small class="muted">WebDAV · ');   // the kind, under a name of the person's own

    // Dropbox: save, open the page, paste the code
    AdminPages::$http = new SbHttp([[200, ['refresh_token' => 'r-token']], [200, ['access_token' => 'a']], [200, ['session_id' => 's']], [200, 'null'], [200, ['id' => 'id:9']], [200, []]]);
    $r = $admin->handle(admin_req('POST', 'backup-place', ['type' => 'dropbox', 'app_key' => 'appkey123', 'keep' => '7'], $html));
    check($r->status === 303 && preg_match('/id=([a-f0-9]{8})&connect=1/', $r->headers['Location'], $m) === 1, 'saved, then connect');
    $p = $admin->handle(admin_req('GET', 'backup-place', [], $html + ['query' => ['id' => $m[1], 'connect' => '1']]))->body;
    contains($p, 'https://www.dropbox.com/oauth2/authorize?client_id=appkey123');
    check(preg_match('/code_challenge=([A-Za-z0-9_-]{43})/', $p, $ch) === 1, 'PKCE');
    check($admin->handle(admin_req('POST', 'backup-place-connect', ['id' => $m[1], 'code' => ' the-code '], $html))->status === 303, 'connected and tested');
    parse_str(AdminPages::$http->asked[0][3], $sent);
    check($sent['code'] === 'the-code' && rtrim(strtr(base64_encode(hash('sha256', $sent['code_verifier'], true)), '+/', '-_'), '=') === $ch[1], 'with the verifier of that page');
    contains((string) file_get_contents($secrets), 'r-token');
    check(!str_contains($admin->handle(admin_req('GET', 'scheduled-backups', [], $html))->body, '<small class="muted">Dropbox · '), 'a place named after its kind doesn\'t say the kind twice');

    // Google Drive: a code to type there, asked again until it was
    AdminPages::$http = new SbHttp([[200, ['device_code' => 'dev', 'user_code' => 'ABCD-EFGH', 'verification_url' => 'https://www.google.com/device', 'expires_in' => 1800]],
        [428, ['error' => 'authorization_pending']], [200, ['refresh_token' => 'g-token', 'access_token' => 'x']],
        [200, ['access_token' => 'a']], [200, ['id' => 'folder1']], [200, '', ['location' => 'https://www.googleapis.com/u']], [200, ['id' => 'f']], [204]]);
    $r = $admin->handle(admin_req('POST', 'backup-place', ['type' => 'drive', 'client_id' => 'cid', 'client_secret' => 'cs', 'keep' => '7'], $html));
    preg_match('/id=([a-f0-9]{8})/', $r->headers['Location'], $m);
    $admin->handle(admin_req('POST', 'backup-place-connect', ['id' => $m[1], 'step' => 'start'], $html));
    contains($admin->handle(admin_req('GET', 'backup-place', [], $html + ['query' => ['id' => $m[1], 'connect' => '1']]))->body, 'ABCD-EFGH');
    $admin->handle(admin_req('POST', 'backup-place-connect', ['id' => $m[1]], $html));
    check(!str_contains((string) file_get_contents($secrets), 'g-token'), 'still waiting');
    check(str_contains($admin->handle(admin_req('POST', 'backup-place-connect', ['id' => $m[1]], $html))->headers['Location'], 'scheduled-backups'), 'connected');
    check(str_contains((string) file_get_contents($secrets), 'g-token') && str_contains((string) file_get_contents($secrets), 'folder1'), 'token and folder kept');

    check($admin->handle(admin_req('POST', 'backup-place-remove', ['id' => $m[1]], $html))->status === 303 && !str_contains((string) file_get_contents($secrets), 'g-token'), 'removed with its secrets');
    AdminPages::$http = null;

    $log = implode("\n", array_column($db->run('SELECT * FROM audit_log')->fetchAll(), 'detail'));
    check(!preg_match('/dav-secret|r-token|g-token|long enough/', $log), 'no secrets in the activity log');
    $file = (new Backup($app))->create();
    $zip = new ZipArchive();
    $zip->open($file);
    check($zip->locateName('secrets.json', ZipArchive::FL_NODIR) === false, 'and none in a backup');

    [$editor, , $app2] = admin_setup('editor');
    sb_enable($app2);
    check($editor->handle(admin_req('GET', 'scheduled-backups', [], $html))->status === 403, 'editors have no access');
});

test('scheduled backups: a due backup starts after an admin page, only where the page can go out first', function () {
    $app = new App(install());
    $c = sb_enable($app);
    $schedule = new Schedule('day', gmdate('H:i', time() - 120), zone: 'UTC');
    (new Config($c))->save(['on' => true, 'since' => time() - 3 * 86400, 'schedule' => $schedule->toArray(), 'parts' => ['content']]);
    Endpoint::plugins($app->root, static fn (): bool => false);
    check(sb_files($app) === [], 'nobody waits for a backup');
    Endpoint::plugins($app->root, static fn (): bool => true);
    check(count(sb_files($app)) === 1, 'made after the page');
    Endpoint::plugins($app->root, static fn (): bool => true);
    check(count(sb_files($app)) === 1, 'once');
});

test('scheduled backups: the Dashboard says when backups fail, are late or don\'t arrive', function () {
    [$admin, , $app] = admin_setup();
    $c = sb_enable($app);
    $html = ['headers' => ['accept' => 'text/html']];
    $dash = static fn (AdminApp $a): string => $a->handle(admin_req('GET', 'dashboard', [], $html))->body;
    check(!str_contains($dash($admin), 'r=scheduled-backups">Take'), 'nothing to say');
    $config = new Config($c);
    $config->save(['on' => true, 'since' => time() - 5 * 86400, 'schedule' => (new Schedule('day', gmdate('H:i', time() - 7 * 3600)))->toArray()]);
    contains($dash($admin), 'A scheduled backup is late');
    $config->savePlace(['id' => 'aaaaaaaa', 'type' => 'webdav', 'name' => 'Office NAS', 'keep' => 1]);
    State::locked($config->dir(), static function (State $s): void {
        $s->data['slot'] = time();
        $s->data['copies']['aaaaaaaa|x.zip'] = ['place' => 'aaaaaaaa', 'file' => 'x.zip', 'made' => 1, 'status' => 'failed', 'tries' => 5, 'next' => 0, 'error' => 'The storage is full.', 'vars' => []];
        $s->save();
    });
    contains($dash($admin), 'Backups are not arriving at: Office NAS');
    contains($admin->handle(admin_req('GET', 'scheduled-backups', [], $html))->body, 'The storage is full.');
});

test('scheduled backups: the plugin is not in Lou\'s own download, because of its SFTP library', function () {
    check(!Manifest::comesWithLou(dirname(__DIR__)) && Manifest::comesWithLou(dirname(__DIR__, 2) . '/forms'), 'the flag in plugin.json');
    check(!isset(Plugins::seeds(install())['scheduled-backups']), 'the installer doesn\'t offer it');
});
