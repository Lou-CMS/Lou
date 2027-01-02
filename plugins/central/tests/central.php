<?php

declare(strict_types=1);

use Lou\Admin\Totp;
use Lou\Admin\Users;
use Lou\App;
use Lou\Backup\Backup;
use Lou\Build\Builder;
use Lou\Build\Job;
use Lou\Db\Database;
use Lou\Http\Request;
use Lou\Http\Response;
use Lou\Plugin\Central\CentralEndpoint;
use Lou\Plugin\Central\Link;
use Lou\Plugin\Central\Status;
use Lou\Plugin\Central\Work;
use Lou\Plugin\Index;
use Lou\Plugin\Manifest;
use Lou\Plugin\Package;
use Lou\Plugin\Plugins;
use Lou\Plugin\Stub;
use Lou\Problems\ProblemLog;
use Lou\Settings;
use Lou\Setup\Release;
use Lou\Support\Fs;

/** Turns the plugin on. */
function central_enable(App $app): void
{
    Plugins::of($app);
    Plugins::installSeed($app, 'central');
    Settings::update($app, static function (array $s): array {
        $s['plugins']['central']['enabled'] = true;
        return $s;
    });
    Plugins::forget($app);
    check(Plugins::of($app)->context('central') !== null, 'loaded: ' . implode(', ', Plugins::of($app)->problems()));
    Status::$certificate = static fn (): int => 1900000000;
}

/** What Lou Central does: signs a message and sends it. @param array<string, mixed> $message */
function central_ask(App $app, array $message, string $pair, ?string $signWith = null): Response
{
    $text = (string) json_encode($message, JSON_UNESCAPED_SLASHES);
    $body = (string) json_encode(['message' => $text, 'signature' => base64_encode(sodium_crypto_sign_detached("lou-central-1\n" . $text, sodium_crypto_sign_secretkey($signWith ?? $pair)))]);
    return Stub::handle($app, 'central', 'central', new Request('POST', headers: ['host' => 'example.com'], body: $body, https: true));
}

/** @return array<string, mixed> */
function central_connect_message(string $code, string $pair): array
{
    return ['action' => 'connect', 'code' => $code, 'key' => base64_encode(sodium_crypto_sign_publickey($pair)), 'name' => "Studio\n<b>", 'address' => 'https://central.example.com'];
}

/** @return array<string, mixed> */
function central_message(string $link, string $action = 'status', ?int $at = null): array
{
    return ['action' => $action, 'link' => $link, 'at' => $at ?? time(), 'once' => bin2hex(random_bytes(16))];
}

/** @return array{string, string} the connection's id and Central's key pair */
function central_connected(App $app, bool $work = false): array
{
    $pair = sodium_crypto_sign_keypair();
    $r = json_decode(central_ask($app, central_connect_message((new Link($app))->newCode('bence', 'https://example.com', $work), $pair), $pair)->body, true);
    return [(string) $r['link'], $pair];
}

function central_error(Response $r): string
{
    return $r->status . ' ' . (json_decode($r->body, true)['error'] ?? '');
}

test('lou central: a code connects once, for 15 minutes, and there is no address without one', function () {
    $app = new App(install());
    central_enable($app);
    $pair = sodium_crypto_sign_keypair();
    check(central_ask($app, central_connect_message('x', $pair), $pair)->status === 404, 'nothing to find before a code is made');
    $link = new Link($app);
    $old = $link->newCode('bence', 'https://example.com');
    $code = $link->newCode('bence', 'https://example.com');
    check(preg_match('/^[a-z2-9]{24}$/', $code) === 1, 'long enough to not be guessed');
    check(!str_contains((string) file_get_contents($app->varDir . '/plugins/central/link.json'), $code), 'stored as a hash');
    check(Stub::handle($app, 'central', 'central', new Request('GET'))->status === 404, 'nothing to see in a browser');
    check(central_error(central_ask($app, central_connect_message($old, $pair), $pair)) === '403 code', 'a newer code replaces the older');
    check(central_error(central_ask($app, central_connect_message($code, $pair), $pair, sodium_crypto_sign_keypair())) === '403 signature', 'whoever connects must have the private key');
    CentralEndpoint::$now = time() + Link::CODE_TTL + 1;
    check(central_ask($app, central_connect_message($code, $pair), $pair)->status === 404, 'too late');
    CentralEndpoint::$now = null;
    $r = central_ask($app, central_connect_message($code, $pair), $pair);
    $data = json_decode($r->body, true);
    check($r->status === 200 && $data['allow'] === ['status'] && $data['site']['url'] === 'https://example.com', $r->body);
    check($link->connection()['name'] === 'Studio <b>', 'one line of text');
    check(central_error(central_ask($app, central_connect_message($code, $pair), $pair)) === '403 code', 'works once');
    check($link->connection()['id'] === $data['link'], 'the connection stays');
});

test('lou central: only signed, fresh requests are answered, each once', function () {
    $app = new App(install());
    central_enable($app);
    [$id, $pair] = central_connected($app);
    $m = central_message($id);
    check(central_error(central_ask($app, $m, $pair, sodium_crypto_sign_keypair())) === '403 signature', 'another key');
    check(central_ask($app, $m, $pair)->status === 200, 'answered');
    check(central_error(central_ask($app, $m, $pair)) === '403 used', 'a recorded request is refused');
    $late = central_ask($app, central_message($id, at: time() - Link::CLOCK - 5), $pair);
    check(central_error($late) === '403 clock' && abs(json_decode($late->body, true)['now'] - time()) < 5, 'old, and the answer says what time it is here');
    check(central_error(central_ask($app, central_message(str_repeat('0', 32)), $pair)) === '403 not-connected', 'an earlier connection');
    foreach (['update', 'restore', 'publish', ...Work::STEPS] as $action) {
        check(central_error(central_ask($app, central_message($id, $action), $pair)) === '403 not-allowed', "nothing but the status: $action");
    }
    check(central_error(central_ask($app, ['once' => 'x'] + central_message($id), $pair)) === '400 bad-request', 'needs a one-time number');
    foreach (['', '[]', '{"message":[]}', '{"message":"1","signature":"x"}', str_repeat('a', 9000)] as $body) {
        check(Stub::handle($app, 'central', 'central', new Request('POST', body: $body))->status === 400, 'refused: ' . substr($body, 0, 40));
    }
    check(count((new Link($app))->data()['seen']) === 9, 'only signed requests are remembered');

    [$id2, $pair2] = central_connected($app);
    check(central_error(central_ask($app, central_message($id), $pair)) === '403 not-connected', 'a new connection replaces the old one');
    check(central_ask($app, central_message($id2, 'disconnect'), $pair2)->status === 200, 'Central can end it');
    check((new Link($app))->connection() === null && central_ask($app, central_message($id2), $pair2)->status === 404, 'and then there is nothing here');
});

test('lou central: the status has versions, problems, backups and the like, and nothing about people', function () {
    [, , $app, $db] = admin_setup();
    central_enable($app);
    Settings::update($app, static function (array $s): array {
        $s['plugins']['forms']['enabled'] = true;
        return $s;
    });
    Plugins::forget($app);
    $db->run('INSERT INTO submissions (form, lang, status, data, created_at) VALUES (?, ?, ?, ?, ?)', ['contact', 'en', 'ok', '{"email":"visitor@example.net"}', gmdate('c')]);
    (new ProblemLog($app->root))->record('email-not-sent', 'forms', 'SMTP refused someone@example.net at ' . $app->root . '/src/Mailer.php');
    (new Backup($app))->create();
    [$id, $pair] = central_connected($app);
    $r = central_ask($app, central_message($id), $pair);
    $s = json_decode($r->body, true)['status'];
    check(!in_array(null, array_diff_key($s, ['disk' => 1]), true), 'every part was read: ' . $r->body);
    check($s['versions']['lou'] === App::VERSION && $s['site']['languages'] === $app->config['languages'], 'versions and site');
    check($s['problems']['new'] === 1 && $s['problems']['list'][0]['text'] === 'An email could not be sent.', 'problems');
    check($s['backups']['count'] === 1 && abs($s['backups']['last'] - time()) < 60, 'backups');
    check($s['certificate']['expires'] === 1900000000, 'certificate');
    check($s['messages'] === ['unread' => 1], 'unread messages');
    check($s['security'] === ['admins' => 1, 'admins_without_2fa' => 1, 'mcp' => $s['security']['mcp']], 'administrators');
    check($s['publishing']['waiting'] === false && $s['maintenance'] === ['on' => false, 'until' => null], 'publishing and maintenance');
    foreach (['visitor@', 'someone@', 'bence', $app->root] as $private) {
        check(!str_contains($r->body, $private), "not sent: $private in $r->body");
    }

    Status::$certificate = static fn (): int => throw new RuntimeException('asked again');
    check(json_decode(central_ask($app, central_message($id), $pair)->body, true)['status']['certificate'] === ['expires' => 1900000000], 'the certificate is not looked up every time');
});

test('lou central: the status says where the admin is, also at a secret or a separate address', function () {
    $root = install();
    $app = new App($root);
    central_enable($app);
    [$id, $pair] = central_connected($app);
    $url = static fn (App $app): mixed => json_decode(central_ask($app, central_message($id), $pair)->body, true)['status']['admin'];
    check($url($app) === ['url' => 'https://example.com' . $app->endpoint('admin.php')], json_encode($url($app)));
    $with = static function (array $more) use ($app, $root): App {
        Settings::update($app, static fn (array $s): array => $more + $s);
        return new App($root);
    };
    $secret = $with(['admin_slug' => 'quiet-harbour-77']);
    check($url($secret) === ['url' => 'https://example.com' . $app->endpoint('quiet-harbour-77')], json_encode($url($secret)));
    $own = $with(['admin_host' => 'admin.example.com']);
    check($url($own) === ['url' => 'https://admin.example.com' . $app->endpoint('quiet-harbour-77')], json_encode($url($own)));
    check($url($with(['admin_host' => 'not a host'])) === ['url' => null], 'a typo in the setting gives no link');
});

test('lou central: a request can\'t choose which server the certificate is read from', function () {
    $app = new App(install());
    central_enable($app);
    [$id, $pair] = central_connected($app);
    $asked = [];
    Status::$certificate = static function (string $host) use (&$asked): ?int {
        $asked[] = $host;
        return null;
    };
    $text = (string) json_encode(central_message($id));
    $body = (string) json_encode(['message' => $text, 'signature' => base64_encode(sodium_crypto_sign_detached("lou-central-1\n" . $text, sodium_crypto_sign_secretkey($pair)))]);
    $r = Stub::handle($app, 'central', 'central', new Request('POST', headers: ['host' => 'intranet.example.net:8443'], body: $body, https: true));
    check($r->status === 200 && $asked === ['example.com'] && !str_contains($r->body, 'intranet'), implode(',', $asked) . $r->body);
});

test('lou central: an admin makes the link with their password, sees the connection and ends it', function () {
    [$admin, , $app, $db] = admin_setup();
    central_enable($app);
    $html = ['headers' => ['accept' => 'text/html']];
    $page = static fn (): string => $admin->handle(admin_req('GET', 'central', [], $html))->body;
    contains($page(), 'Make a connection link');
    contains($page(), 'r=central"');
    check($admin->handle(admin_req('POST', 'central-code', ['password' => 'wrong']))->status === 422 && (new Link($app))->codeUntil() === null, 'needs the password');
    $made = $admin->handle(admin_req('POST', 'central-code', ['password' => 'correct horse battery'], $html))->body;
    check(preg_match('~https://example\.com(/[a-z0-9_-]+)/central\.php#([a-z2-9]{24})~', $made, $m) === 1, 'the address and the code in one');
    check($m[1] === $app->endpoint(), 'the endpoint folder of this site');
    contains($made, 'I pasted it');
    check(!str_contains($page(), $m[2]) && str_contains($page(), 'waiting to be used'), 'shown once');

    $pair = sodium_crypto_sign_keypair();
    check(central_ask($app, central_connect_message($m[2], $pair), $pair)->status === 200, 'connected');
    contains($page(), 'Studio &lt;b&gt;');
    contains($page(), 'https://central.example.com');
    check($admin->handle(admin_req('POST', 'central-disconnect', [], $html))->status === 303 && (new Link($app))->connection() === null, 'disconnected');
    $log = array_column($db->run('SELECT action FROM audit_log')->fetchAll(), 'action');
    check(array_values(array_intersect($log, ['central-code-refused', 'central-code', 'central-connect', 'central-disconnect'])) === ['central-code-refused', 'central-code', 'central-connect', 'central-disconnect'], implode(',', $log));
    check(!str_contains(json_encode($db->run('SELECT * FROM audit_log')->fetchAll()), $m[2]), 'in the activity log, without the code');

    // backups and updates: chosen with the link, changed later with the password, taken back without it
    $link = new Link($app);
    $admin->handle(admin_req('POST', 'central-code', ['password' => 'correct horse battery', 'work' => '1'], $html));
    check($link->data()['code']['allow'] === Link::ALLOW_WORK, 'chosen with the link');
    central_connected($app);
    contains($page(), 'Not allowed');
    check(!str_contains($page(), 'Stop allowing'), 'nothing to take back yet');
    check($admin->handle(admin_req('POST', 'central-allow', ['password' => 'wrong', 'work' => '1']))->status === 422 && !$link->allowsWork(), 'needs the password');
    check($admin->handle(admin_req('POST', 'central-allow', ['password' => 'correct horse battery', 'work' => '1'], $html))->status === 303 && $link->allowsWork(), 'allowed');
    contains($page(), 'Stop allowing');
    check(!str_contains($page(), 'Not allowed'), 'and the page says so');
    check($admin->handle(admin_req('POST', 'central-allow', [], $html))->status === 303 && !$link->allowsWork(), 'taken back');
    $link->disconnect();

    // with two-step login on, the password alone is not enough
    $users = new Users($app->varDir . '/users.json');
    $secret = Totp::newSecret();
    $users->enableTotp('bence', $secret, 0, time());
    contains($page(), 'name="code"');
    check($admin->handle(admin_req('POST', 'central-code', ['password' => 'correct horse battery']))->status === 422, 'two-step code missing');
    check((new Link($app))->codeUntil() === null, 'no code made');

    [$editor, , $app2] = admin_setup('editor');
    central_enable($app2);
    check($editor->handle(admin_req('GET', 'central', [], $html))->status === 403, 'editors have no access');
});

/** Asks for a step. @return array<string, mixed> */
function central_step(App $app, string $id, string $pair, string $step, string $run, array $more = []): array
{
    $r = central_ask($app, $more + ['run' => $run] + central_message($id, $step), $pair);
    return ['http' => $r->status] + (array) json_decode($r->body, true);
}

/** GitHub with a Lou release and, for plugins, newer versions of these ids. @param list<string> $plugins */
function central_github(string $version, array $keys, array $plugins = []): FakeReleaseHttp
{
    $base = 'https://github.com/Lou-CMS/Lou/releases/download';
    $answers = ['https://api.github.com/repos/Lou-CMS/Lou/releases/latest' => json_encode(['tag_name' => "v$version", 'assets' => [
        ['name' => "lou-$version.zip", 'browser_download_url' => "$base/v$version/lou-$version.zip"]]])];
    if (version_compare($version, App::VERSION, '>')) {
        $answers["$base/v$version/lou-$version.zip"] = (string) file_get_contents(release_zip($version, $keys));
    }
    $zips = [];
    foreach ($plugins ?: ['forms'] as $id) {
        $dir = temp_dir() . "/$id";
        Fs::copyDir(dirname(__DIR__, 2) . "/$id", $dir);
        if ($plugins) {
            editJson("$dir/plugin.json", static fn (array $m): array => ['version' => '9.9.9'] + $m);
        }
        $zips[] = $zip = Package::build($dir, temp_dir(), $keys['secret']);
        $answers["$base/plugins/" . basename($zip)] = (string) file_get_contents($zip);
    }
    $index = Index::build($zips, null, "$base/plugins", $keys['secret']);
    $answers["$base/plugins/plugins.json"] = $index['json'];
    $answers["$base/plugins/plugins.json.sig"] = (string) $index['sig'];
    return new FakeReleaseHttp(array_map(static fn (string $body): array => ['status' => 200, 'body' => $body], $answers));
}

test('lou central: an update runs in steps: backup, Lou, plugins, rebuild, and a repeated step does nothing twice', function () {
    $app = new App(install());
    central_enable($app);
    (new Builder($app))->build();
    [$id, $pair] = central_connected($app, true);
    $keys = Release::keyPair();
    Work::$publicKey = $keys['public'];
    Work::$http = $http = central_github(newerVersion(), $keys, ['forms', 'central']);
    $run = bin2hex(random_bytes(16));
    $step = static fn (string $s, array $more = []): array => central_step($app, $id, $pair, $s, $run, $more);

    check($step('prepare', ['run' => 'x'])['error'] === 'bad-request', 'needs a run id');
    check($step('lou', ['version' => newerVersion()])['error'] === 'failed', 'not before the backup');
    $p = $step('prepare');
    check($p['to'] === newerVersion() && $p['lou'] === App::VERSION && $p['problem'] === null && !$p['rebuild'], json_encode($p));
    check(array_column($p['plugins'], 'to', 'id') === ['forms' => '9.9.9', 'central' => '9.9.9'], 'plugins, this one last');
    check(!is_dir($app->root . '/src') && (new Backup($app))->all() === [], 'prepare changes nothing');
    check($step('plugins')['error'] === 'failed', 'plugins not before the backup either');

    check($step('backup')['done'] === true && $step('backup')['size'] > 1000, 'backup');
    $made = array_column((new Backup($app))->all(), 'file');
    check(count($made) === 1 && str_starts_with($made[0], 'central-'), 'one, though asked twice: ' . implode(',', $made));

    check($step('lou', ['version' => '0.98.0'])['error'] === 'failed' && !is_dir($app->root . '/src'), 'only the version that was found');
    $lou = $step('lou', ['version' => newerVersion()]);
    check($lou['done'] === true && $lou['from'] === App::VERSION && $lou['to'] === newerVersion(), json_encode($lou));
    contains((string) file_get_contents($app->root . '/src/App.php'), "VERSION = '" . newerVersion() . "'");
    $n = count($http->urls);
    check($step('lou', ['version' => newerVersion()]) === $lou && count($http->urls) === $n, 'the same answer, no second download');

    $r = $step('plugins');
    check($r['done'] === true && array_column($r['plugins'], 'to', 'id') === ['forms' => '9.9.9', 'central' => '9.9.9'], json_encode($r));
    check(Manifest::fromDir($app->root . '/plugins/forms', true)->version === '9.9.9', 'installed');

    Work::$seconds = 0.0;   // one part per request
    $parts = [];
    do {
        $r = $step('rebuild');
        $parts[] = $r['percent'] ?? 100;
    } while (!$r['done'] && count($parts) < 60);
    check($r['done'] === true && count($parts) > 2 && $parts[0] < 90, implode(',', $parts));
    check(Job::active($app) === null, 'nothing left behind');
    $db = new Database($app->databaseFile());
    $log = array_column($db->run("SELECT action FROM audit_log WHERE source = 'central' OR action = 'rebuild'")->fetchAll(), 'action');
    check($log === ['central-connect', 'backup', 'update', 'plugin-update', 'plugin-update', 'rebuild'], implode(',', $log));
    [Work::$http, Work::$publicKey, Work::$seconds] = [null, null, null];
});

test('lou central: what is in the way of an update is said before anything changes', function () {
    $root = install();
    $app = new App($root);
    central_enable($app);
    [$id, $pair] = central_connected($app, true);
    $keys = Release::keyPair();
    Work::$publicKey = $keys['public'];
    $prepare = static fn (): array => central_step($app, $id, $pair, 'prepare', bin2hex(random_bytes(16)));

    Work::$http = central_github(App::VERSION, $keys);
    $r = $prepare();
    check($r['to'] === null && $r['plugins'] === [] && $r['problem'] === null, 'nothing newer: ' . json_encode($r));
    $next = newerVersion();
    editJson($app->root . '/plugins/central/plugin.json', static fn (array $m): array => ['lou' => ">=0.1 <$next"] + $m);   // a plugin that stops at the next version
    Plugins::forget($app);
    Work::$http = new FakeReleaseHttp([
        'https://api.github.com/repos/Lou-CMS/Lou/releases/latest' => ['status' => 200, 'body' => (string) json_encode(['tag_name' => "v$next", 'assets' => [
            ['name' => "lou-$next.zip", 'browser_download_url' => "https://github.com/Lou-CMS/Lou/releases/download/v$next/lou-$next.zip"]]])]]);
    check($prepare()['problem'] === 'plugin', 'this plugin would be off after the update, so it has to be updated first');
    Work::$http = new FakeReleaseHttp([]);
    $r = $prepare();
    check($r['http'] === 409 && $r['error'] === 'failed' && $r['text'] !== '', 'GitHub does not answer: ' . json_encode($r));
    $job = Job::start($app, Job::PUBLISH, 'bence');
    check($prepare()['problem'] === 'publish', 'an unfinished publish');
    $r = central_step($app, $id, $pair, 'rebuild', bin2hex(random_bytes(16)));
    check($r['error'] === 'failed' && $job->unfinished() && Job::active($app)?->id === $job->id, 'and it is not touched');
    Fs::ensureDir("$root/.git");
    check($prepare()['problem'] === 'by-hand', 'a Git copy');
    [Work::$http, Work::$publicKey] = [null, null];
});

test('lou central: the newest three of its own backups stay, and a step that is still running is not started again', function () {
    $app = new App(install());
    central_enable($app);
    [$id, $pair] = central_connected($app, true);
    $dir = (new Backup($app))->backupDir();
    Fs::ensureDir($dir);
    foreach (['central-x-20260101-000000-aaaaaaaaaaaa', 'central-x-20260103-000000-aaaaaaaaaaaa', 'central-x-20260102-000000-aaaaaaaaaaaa', 'lou-backup-x-20250101-000000-aaaaaaaaaaaa', 'scheduled-x-20250101-000000-aaaaaaaaaaaa'] as $f) {
        file_put_contents("$dir/$f.zip", 'x');
    }
    $lock = fopen($app->varDir . '/plugins/central/work.lock', 'c');
    flock($lock, LOCK_EX);
    $run = bin2hex(random_bytes(16));
    $r = central_step($app, $id, $pair, 'backup', $run);
    check($r['done'] === false && $r['busy'] === true && count(glob("$dir/*.zip")) === 5, 'busy');
    flock($lock, LOCK_UN);
    check(central_step($app, $id, $pair, 'backup', $run)['done'] === true, 'made');
    $left = array_map(basename(...), glob("$dir/*-x-*.zip"));
    sort($left);
    check($left === ['central-x-20260102-000000-aaaaaaaaaaaa.zip', 'central-x-20260103-000000-aaaaaaaaaaaa.zip', 'lou-backup-x-20250101-000000-aaaaaaaaaaaa.zip', 'scheduled-x-20250101-000000-aaaaaaaaaaaa.zip'], implode(',', $left));
});
