<?php

declare(strict_types=1);

use Lou\Admin\Users;
use Lou\App;
use Lou\Build\Builder;
use Lou\Env;
use Lou\Http\HttpClient;
use Lou\Http\Request;
use Lou\Integrations;
use Lou\LouException;
use Lou\Problems\ProblemLog;
use Lou\Setup\Deployer;
use Lou\Setup\Installer;
use Lou\Setup\InstallerApp;
use Lou\Setup\Release;
use Lou\Setup\Requirements;
use Lou\Setup\SiteArchive;
use Lou\Setup\UpdateNotice;
use Lou\Setup\Updater;
use Lou\Support\Fs;

/** A release zip of this checkout. $keys: a key pair to sign with (installs then trust its public key). */
function release_zip(string $version = '1.90.0', ?array $keys = null): string
{
    return (new Release(dirname(__DIR__, 2), $keys['public'] ?? false))->build(temp_dir(), $version, $keys['secret'] ?? null);
}

/** What a fresh unzip of a release looks like: <dir>/lou with public/install.php in it. */
function unpacked_release(): string
{
    $dir = temp_dir();
    $zip = new ZipArchive();
    $zip->open(release_zip(App::VERSION));
    $zip->extractTo($dir);
    $zip->close();
    return "$dir/lou";
}

/** Every requirement met, whatever this PHP has. */
function all_ok(string $root): Requirements
{
    return new Requirements($root, fn () => true, fn () => true, 80300, '256M');
}

function install_form(Installer $i, array $over = []): array
{
    return $over + [
        'key' => $i->key(), 'base_url' => 'https://www.pelda.hu/', 'starter' => 'example',
        'admin_user' => 'bence', 'admin_password' => 'jelszo-12345', 'admin_password2' => 'jelszo-12345',
        'mail_transport' => 'log', 'mail_from' => 'web@pelda.hu', 'mail_port' => '587', 'mail_secure' => 'tls',
    ];
}

/** Rewrites one entry of a zip. */
function zip_put(string $file, string $name, string $data): void
{
    $zip = new ZipArchive();
    $zip->open($file);
    $zip->addFromString($name, $data);
    $zip->close();
}

final class FakeReleaseHttp implements HttpClient
{
    /** @var list<string> */
    public array $urls = [];

    /** @param array<string, array{status: int, body: string}> $responses by URL */
    public function __construct(private readonly array $responses)
    {
    }

    public function request(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $this->urls[] = $url;
        return $this->responses[$url] ?? ['status' => 404, 'body' => ''];
    }
}

// ------------------------------------------------------------------------- release zips

test('release: the zip holds code, a starter and the installer, never site/, var/ or secrets', function () {
    $file = release_zip('1.2.3');
    check(basename($file) === 'lou-1.2.3.zip' && is_file("$file.sha256"), 'zip + checksum file');
    contains((string) file_get_contents("$file.sha256"), hash_file('sha256', $file));
    $zip = new ZipArchive();
    $zip->open($file);
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    foreach (['lou/lou', 'lou/src/App.php', 'lou/stubs/_lou/admin.php', 'lou/vendor-bundled/phpmailer/PHPMailer.php',
              'lou/starters/example/config.json', 'lou/public/install.php', 'lou/public/index.php', 'lou/release.json'] as $n) {
        check(in_array($n, $names, true), "missing $n");
    }
    foreach ($names as $n) {
        check(!preg_match('#^lou/(site|var|tests|public/_lou|\.git)/|\.env\.php$#', $n), "must not ship $n");
    }
    contains((string) $zip->getFromName('lou/src/App.php'), "public const VERSION = '1.2.3';");
    $manifest = json_decode((string) $zip->getFromName('lou/release.json'), true);
    check($manifest['version'] === '1.2.3' && isset($manifest['files']['src/App.php']), 'manifest lists the files');
    check($zip->locateName('lou/release.sig') === false, 'not signed without a key');
    $zip->getExternalAttributesName('lou/src/App.php', $os, $attr);
    check(($attr >> 16) === 0100644, 'files are not world-writable');
    $zip->close();
});

test('release: the key file may hold several keys, so the signing key can be replaced without locking installs out', function () {
    if (!function_exists('sodium_crypto_sign_keypair')) {
        return;
    }
    [$old, $new, $other] = [Release::keyPair(), Release::keyPair(), Release::keyPair()];
    $both = Release::keysIn("# the key since 2026\n{$old['public']}\n\n  # its replacement\n{$new['public']}\r\n");
    check($both === "{$old['public']}\n{$new['public']}", 'one key per line, notes and empty lines left out');
    check(Release::keysIn("# nothing yet\n\n") === null && Release::keysIn($old['public'] . "\n") === $old['public'], 'none, and one as before');

    // an install that trusts both accepts a release signed with either, and no other
    foreach (['old' => $old, 'new' => $new] as $which => $keys) {
        $zip = release_zip('2.0.0', $keys);
        check(Release::extract($zip, temp_dir() . '/x', $both)['signed'], "signed with the $which key");
        check(Release::inspect($zip, $both)['signature'] === 'valid', "the $which key's signature reads as valid");
    }
    $zip = release_zip('2.0.0', $other);
    check(Release::inspect($zip, $both)['signature'] === 'invalid', 'a key that is not in the file');
    try {
        Release::extract($zip, temp_dir() . '/x', $both);
        check(false, 'a stranger\'s key must fail');
    } catch (LouException $e) {
        contains($e->getMessage(), 'signature is not valid');
    }
    // an install that only has the old key refuses the new one: so the new key goes out first, signed with the old
    check(Release::inspect(release_zip('2.0.0', $new), $old['public'])['signature'] === 'invalid', 'the old install does not know the new key yet');

    // building: the secret has to belong to one of the keys installs trust
    check(Release::keyMatches($old['secret'], $both) && Release::keyMatches($new['secret'], $both) && !Release::keyMatches($other['secret'], $both), 'which secrets fit');
    $source = dirname(__DIR__, 2);
    check(is_file((new Release($source, $both))->build(temp_dir(), '2.0.0', $new['secret'])), 'built with the new key');
    try {
        (new Release($source, $both))->build(temp_dir(), '2.0.0', $other['secret']);
        check(false, 'a secret no install trusts');
    } catch (LouException $e) {
        contains($e->getMessage(), 'LOU_SIGNING_KEY does not match');
    }
    // one signature check for everything signed: the plugin list and plugin zips use the same keys
    $sig = Release::sign('a plugin list', $new['secret']);
    check(Release::verify('a plugin list', $sig, $both) && !Release::verify('another list', $sig, $both) && !Release::verify('a plugin list', $sig, $other['public']), 'any signed text');
});

test('release: signed zips verify; a changed, extra or unsigned file is refused', function () {
    if (!function_exists('sodium_crypto_sign_keypair')) {
        return;
    }
    $keys = Release::keyPair();
    $file = release_zip('2.0.0', $keys);
    $r = Release::extract($file, temp_dir() . '/x', $keys['public']);
    check($r['signed'] && $r['version'] === '2.0.0', 'signed release accepted');

    $other = Release::keyPair();
    try {
        Release::extract($file, temp_dir() . '/x', $other['public']);
        check(false, 'another key must fail');
    } catch (LouException $e) {
        contains($e->getMessage(), 'signature is not valid');
    }

    $cases = [
        'changed file'  => fn ($f) => zip_put($f, 'lou/src/App.php', '<?php // evil'),
        'extra file'    => fn ($f) => zip_put($f, 'lou/src/Evil.php', '<?php // evil'),
        'outside lou/'  => fn ($f) => zip_put($f, 'evil.php', '<?php'),
        'new manifest'  => function ($f) {
            $zip = new ZipArchive();
            $zip->open($f);
            $m = json_decode((string) $zip->getFromName('lou/release.json'), true);
            $m['files']['src/App.php'] = hash('sha256', '<?php // evil');
            $zip->addFromString('lou/release.json', json_encode($m));
            $zip->addFromString('lou/src/App.php', '<?php // evil');
            $zip->close();
        },
    ];
    foreach ($cases as $label => $tamper) {
        $copy = temp_dir() . '/t.zip';
        copy($file, $copy);
        $tamper($copy);
        $into = temp_dir() . '/x';
        try {
            Release::extract($copy, $into, $keys['public']);
            check(false, "$label must be refused");
        } catch (LouException) {
        }
        check(!is_dir($into), "$label: nothing left behind");
    }

    $unsigned = release_zip('2.0.0');
    try {
        Release::extract($unsigned, temp_dir() . '/x', $keys['public']);
        check(false, 'unsigned must fail when a key is trusted');
    } catch (LouException $e) {
        contains($e->getMessage(), 'not signed');
    }
    try {
        (new Release(dirname(__DIR__, 2), $keys['public']))->build(temp_dir(), '2.0.0', null);
        check(false, 'building unsigned with a trusted key must fail');
    } catch (LouException $e) {
        contains($e->getMessage(), 'LOU_SIGNING_KEY');
    }
    $smoke = (new Release(dirname(__DIR__, 2), $keys['public']))->build(temp_dir(), '2.0.0', null, true);
    check(is_file($smoke), 'an explicitly unsigned build (CI smoke test) is allowed');
    try {
        (new Release(dirname(__DIR__, 2), $keys['public']))->build(temp_dir(), '2.0.0', $other['secret']);
        check(false, 'signing with the wrong key must fail');
    } catch (LouException $e) {
        contains($e->getMessage(), 'does not match');
    }
});

// ------------------------------------------------------------------------- updates

test('update: swaps in the code from a release zip, keeps site/, var/ and .env.php, asks for a rebuild', function () {
    $target = temp_dir() . '/lou';
    (new Deployer(dirname(__DIR__, 2)))->deploy($target);
    (new Builder(new App($target)))->build();
    Fs::write("$target/site/content/marker", 'edited on the server');
    Fs::write("$target/.env.php", "<?php return [];\n");
    Fs::write("$target/src/Stale.php", 'gone in the new version');

    $u = new Updater(new App($target), new FakeReleaseHttp([]), false);
    check(!Updater::needsRebuild(new App($target)), 'fresh build matches the code');
    $r = $u->apply(release_zip('1.90.0'));
    check($r['to'] === '1.90.0' && !$r['signed'], 'updated');
    contains((string) file_get_contents("$target/src/App.php"), "'1.90.0'");
    check(!is_file("$target/src/Stale.php"), 'code replaced whole');
    check(is_file("$target/site/content/marker") && is_file("$target/.env.php") && is_file("$target/public/index.html"), 'site, secrets and live build kept');
    check(is_dir("$target/starters/example"), 'starters come along');
    check(!is_dir("$target/site/../var/updates") || glob("$target/var/updates/.unpacked-*") === [], 'nothing left unpacked');
    // (needsRebuild is seen by the next request, which loads the new App class: covered in the admin test)

    try {
        $u->apply(release_zip('0.0.1'));
        check(false, 'older versions need force');
    } catch (LouException $e) {
        contains($e->getMessage(), 'older');
    }
    $u->apply(release_zip('0.0.1'), true);

    Fs::writeJson("$target/var/deployed-from.json", ['source' => dirname(__DIR__, 2)]);
    try {
        $u->apply(release_zip('1.90.0'));
        check(false, 'installs deployed from a clone update from the clone');
    } catch (LouException $e) {
        contains($e->getMessage(), 'deployed from the Git clone');
    }
    unlink("$target/var/deployed-from.json");

    mkdir("$target/.git");
    try {
        $u->apply(release_zip('1.90.0'));
        check(false, 'git checkouts update with git');
    } catch (LouException $e) {
        contains($e->getMessage(), 'Git checkout');
    }
});

test('update: the replaced version is kept, and going back restores the code but leaves content, settings and plugins that fit', function () {
    $target = temp_dir() . '/lou';
    (new Deployer(dirname(__DIR__, 2)))->deploy($target);
    $app = new App($target);
    foreach (['forms', 'lightbox'] as $id) {
        Lou\Plugin\Store::swapIn($app, "$target/starters/plugins/$id", $id, true);
    }
    $u = new Updater($app, new FakeReleaseHttp([]), false);
    check($u->previous() === null, 'nothing to go back to on a fresh install');
    try {
        $u->goBack();
        check(false, 'going back needs a kept version');
    } catch (LouException $e) {
        contains($e->getMessage(), 'no previous version');
    }
    Fs::write("$target/src/Mark.php", '<?php // only in the old version');
    $code = fn (): array => array_map(fn (string $f) => sha1_file("$target/$f"), Fs::files("$target/src") ? array_map(fn ($f) => "src/$f", Fs::files("$target/src")) : []);
    $before = $code();
    $u->apply(release_zip('1.90.0'));
    check(!is_file("$target/src/Mark.php") && $u->previous()['version'] === App::VERSION, 'updated, the old version is offered');
    check(glob("$target/var/.previous-*") === [], 'nothing half-copied left');
    $u->apply(release_zip('1.90.0'));
    check($u->previous()['version'] === App::VERSION, 'installing the same version again keeps the one from before');

    // since the update: new content, and plugin versions of which only one still runs on the old Lou
    Fs::write("$target/site/content/marker", 'written after the update');
    editJson("$target/plugins/forms/plugin.json", fn ($d) => ['version' => '99.0.0', 'lou' => '>=9.0'] + $d);
    editJson("$target/plugins/lightbox/plugin.json", fn ($d) => ['version' => '99.0.0'] + $d);

    Fs::write("$target/var/previous/src/Extra.php", '<?php // not from Lou');
    try {
        $u->goBack();
        check(false, 'a changed copy must be refused');
    } catch (LouException $e) {
        contains($e->getMessage(), 'was changed');
    }
    unlink("$target/var/previous/src/Extra.php");
    $mark = (string) file_get_contents("$target/var/previous/src/Mark.php");
    Fs::write("$target/var/previous/src/Mark.php", '<?php // edited');
    try {
        $u->goBack();
        check(false, 'an edited file must be refused');
    } catch (LouException $e) {
        contains($e->getMessage(), 'was changed');
    }
    contains((string) file_get_contents("$target/src/App.php"), "'1.90.0'", 'refused before anything changed');
    Fs::write("$target/var/previous/src/Mark.php", $mark);

    $r = $u->goBack();
    check($r === ['from' => '1.90.0', 'to' => App::VERSION, 'plugins' => ['forms']], 'went back: ' . json_encode($r));
    check($code() === $before, 'exactly the old code');
    check(file_get_contents("$target/site/content/marker") === 'written after the update', 'content stays as it is now');
    check(Fs::readJson("$target/plugins/forms/plugin.json")['version'] !== '99.0.0', 'a plugin that needs the newer Lou goes back');
    check(Fs::readJson("$target/plugins/lightbox/plugin.json")['version'] === '99.0.0', 'one that runs on both stays');
    check($u->previous() === null, 'once back, there is nothing further to go back to');

    // an update Lou didn't make (FTP) replaces another version than the kept one
    $u->apply(release_zip('1.90.0'));
    Fs::write("$target/src/App.php", str_replace("'1.90.0'", "'1.90.1'", (string) file_get_contents("$target/src/App.php")));
    check($u->previous() === null, 'the kept version is not offered after an update by hand');
});

test('update: the request that replaced the code leaves the work after the page to the next one', function () {
    $target = temp_dir() . '/lou';
    (new Deployer(dirname(__DIR__, 2)))->deploy($target);
    $app = new App($target);
    Lou\Plugin\Store::swapIn($app, "$target/starters/plugins/forms", 'forms', true);
    Lou\Settings::put($app, 'plugins', ['forms' => ['enabled' => true]]);
    $new = temp_dir();
    $zip = new ZipArchive();
    $zip->open(release_zip('1.90.0'));
    $zip->extractTo($new);
    $zip->close();
    // a new Plugins that calls what the Manifest loaded before the swap doesn't have (0.19.0 → 0.20.0 did)
    $file = "$new/lou/src/Plugin/Plugins.php";
    $old = (string) file_get_contents($file);
    Fs::write($file, str_replace('$m->misfit()', '$m->onlyInTheNewVersion()', $old));
    check($old !== file_get_contents($file), 'Plugins.php was changed');
    // in a process of its own, where only what the update needs is loaded, like in admin.php
    $run = function (string $do) use ($target, $new): string {
        $php = 'require $argv[1] . "/src/autoload.php"; $app = new Lou\App($argv[1]);' . $do . 'Lou\Admin\Endpoint::after($app, $argv[1]); echo "done";';
        return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($php) . ' ' . escapeshellarg($target) . ' ' . escapeshellarg("$new/lou") . ' 2>&1');
    };
    $log = fn (): string => (string) @file_get_contents("$target/var/logs/error.log");
    $out = $run('(new Lou\Setup\PreviousVersion($app))->keep("1.90.0"); (new Lou\Setup\Deployer($argv[2]))->deploy($argv[1]);');
    check($out === 'done' && $log() === '', $out . $log());
    $out = $run('');
    check($out === 'done', $out);
    contains($log(), 'onlyInTheNewVersion', 'the next request does that work (here with a method that exists nowhere)');
});

test('update: when the new version does not start, the kept copy\'s own command goes back', function () {
    $target = temp_dir() . '/lou';
    (new Deployer(dirname(__DIR__, 2)))->deploy($target);
    $run = function (string $cmd) use ($target): array {
        exec('cd ' . escapeshellarg($target) . ' && ' . escapeshellarg(PHP_BINARY) . " $cmd 2>&1", $out, $code);
        return [$code, implode("\n", $out)];
    };
    (new Updater(new App($target), new FakeReleaseHttp([]), false))->apply(release_zip('1.90.0'));
    Fs::write("$target/src/Support/Fs.php", '<?php this is broken');
    check($run('lou update --back')[0] !== 0, 'the new version does not start');
    [$code, $out] = $run('var/previous/lou update --back --root=.');
    check($code === 0, $out);
    contains($out, 'Went back from Lou 1.90.0 to ' . App::VERSION);
    check(Fs::readJson("$target/var/live.json")['lou'] === App::VERSION, 'and the site is built with it');
    [$code, $out] = $run('lou update --back');
    check($code !== 0 && str_contains($out, 'no previous version'), $out);
});

test('admin: Updates offers the version before the last update and goes back to it', function () {
    [$admin, , $app] = admin_setup();
    Fs::write($app->root . '/src/App.php', (string) file_get_contents(dirname(__DIR__, 2) . '/src/App.php'));
    Fs::write($app->root . '/lou', 'x');
    $admin->useUpdater(new Updater($app, new FakeReleaseHttp([]), false));
    $html = ['headers' => ['accept' => 'text/html']];
    $page = fn (): string => $admin->handle(admin_req('GET', 'updates', [], $html))->body;
    check(!str_contains($page(), 'update-back'), 'nothing offered without a kept version');
    $admin->handle(admin_req('POST', 'update-upload', [], $html, ['release' => ['tmp_name' => release_zip('1.90.0'), 'error' => UPLOAD_ERR_OK, 'name' => 'lou-1.90.0.zip']]));
    contains($page(), 'Go back to Lou ' . App::VERSION);

    [$editor] = admin_setup('editor');
    check($editor->handle(admin_req('POST', 'update-back', [], $html))->status === 403, 'admins only');

    $r = $admin->handle(admin_req('POST', 'update-back', [], $html));
    check($r->status === 303, 'redirects: ' . strip_tags($r->body));
    contains((string) file_get_contents($app->root . '/src/App.php'), "VERSION = '" . App::VERSION . "'");
    contains($page(), 'Went back from 1.90.0 to ' . App::VERSION);
    check(!str_contains($page(), 'update-back'), 'offered once');
    $log = (new Lou\Db\Database($app->databaseFile()))->run("SELECT detail FROM audit_log WHERE action = 'update' ORDER BY id DESC LIMIT 1")->fetchColumn();
    check($log === '1.90.0 → ' . App::VERSION . ' (went back)', (string) $log);
});

test('update: release downloads are trusted from the repository updates come from, and no other', function () {
    $root = install();
    $asset = 'https://github.com/' . Updater::REPO . '/releases/download/v1.91.0/lou-1.91.0.zip';
    $release = fn (string $asset) => ['status' => 200, 'body' => json_encode(['tag_name' => 'v1.91.0', 'assets' => [['name' => 'lou-1.91.0.zip', 'browser_download_url' => $asset]]])];
    check(Updater::REPO === 'Lou-CMS/Lou' && (new Updater(new App($root), new FakeReleaseHttp([]), false))->trustedRepos() === [Updater::REPO], 'one address');
    $elsewhere = new Updater(new App($root), new FakeReleaseHttp(['https://api.github.com/repos/' . Updater::REPO . '/releases/latest' => $release('https://github.com/acme/lou-fork/releases/download/v1.91.0/lou-1.91.0.zip')]), false);
    try {
        $elsewhere->check();
        check(false, 'a release that links its zip somewhere else is refused');
    } catch (LouException $e) {
        contains($e->getMessage(), 'no lou-1.91.0.zip');
    }

    // an install that names its own repository trusts only that one
    editConfig($root, fn () => ['format' => 2, 'updates' => ['repo' => 'acme/lou-fork']]);
    $own = new Updater(new App($root), new FakeReleaseHttp(['https://api.github.com/repos/acme/lou-fork/releases/latest' => $release($asset)]), false);
    check($own->trustedRepos() === ['acme/lou-fork'], 'the configured repository');
    check($own->releasesPage() === 'https://github.com/acme/lou-fork/releases', 'the releases page follows a configured repository');
    try {
        $own->check();
        check(false, 'a download outside the configured repository is refused');
    } catch (LouException $e) {
        contains($e->getMessage(), 'no lou-1.91.0.zip');
    }
});

test('update: checks GitHub for the latest release only when asked, then downloads that asset', function () {
    $root = install();
    $zip = release_zip('1.91.0');
    $api = 'https://api.github.com/repos/' . Updater::REPO . '/releases/latest';
    $asset = 'https://github.com/' . Updater::REPO . '/releases/download/v1.91.0/lou-1.91.0.zip';
    $http = new FakeReleaseHttp([
        $api   => ['status' => 200, 'body' => json_encode(['tag_name' => 'v1.91.0', 'html_url' => 'https://github.com/x', 'published_at' => '2026-11-25T00:00:00Z',
                   'assets' => [['name' => 'lou-1.91.0.zip.sha256', 'browser_download_url' => "$asset.sha256"], ['name' => 'lou-1.91.0.zip', 'browser_download_url' => $asset]]])],
        $asset => ['status' => 200, 'body' => (string) file_get_contents($zip)],
    ]);
    $u = new Updater(new App($root), $http, false);
    check($http->urls === [], 'no request until asked');
    try {
        $u->download();
        check(false, 'download needs a check first');
    } catch (LouException) {
    }
    $c = $u->check();
    check($c['version'] === '1.91.0' && $c['newer'] && $c['url'] === $asset, 'latest release found');
    check($u->lastCheck()['version'] === '1.91.0', 'remembered');
    $file = $u->download();
    check(hash_file('sha256', $file) === hash_file('sha256', $zip), 'downloaded the zip');

    $none = new Updater(new App($root), new FakeReleaseHttp([$api => ['status' => 200, 'body' => json_encode(['tag_name' => 'v1.92.0', 'assets' => []])]]), false);
    try {
        $none->check();
        check(false, 'a release without the zip fails');
    } catch (LouException $e) {
        contains($e->getMessage(), 'no lou-1.92.0.zip');
    }
});

test('update: the candidates channel (.env.php) follows release candidates and releases, whichever is newest', function () {
    $root = install();
    $m = max(1, (int) App::VERSION);   // the major version a normal update may reach
    $next = $m + 1;
    $base = 'https://github.com/' . Updater::REPO . '/releases/download';
    $release = static fn (string $tag, array $more = []): array => $more + ['tag_name' => $tag, 'html_url' => "https://github.com/x/$tag",
        'prerelease' => str_contains($tag, '-'), 'assets' => [['name' => 'lou-' . ltrim($tag, 'v') . '.zip', 'browser_download_url' => "$base/$tag/lou-" . ltrim($tag, 'v') . '.zip']]];
    $list = [
        $release(Updater::MAIN_TAG), $release("v$next.0.0"), $release("v$next.1.0-rc.1"), $release("v$m.95.0", ['draft' => true]), $release("v$m.91.0-beta.1"),
        $release("v$m.91.0-rc.2"), $release("v$m.91.0-rc.10"), $release("v$m.91.0-rc.1"), $release("v$m.90.0"), 'nonsense',
    ];
    $listApi = 'https://api.github.com/repos/' . Updater::REPO . '/releases?per_page=100';
    $latestApi = 'https://api.github.com/repos/' . Updater::REPO . '/releases/latest';
    $answers = fn (array $list): array => [$listApi => ['status' => 200, 'body' => json_encode($list)], $latestApi => ['status' => 200, 'body' => json_encode($release("v$m.90.0"))]];

    // the stable channel never sees a candidate: it asks for the latest full release only
    $http = new FakeReleaseHttp($answers($list));
    $c = (new Updater(new App($root), $http, false))->check();
    check($c['version'] === "$m.90.0" && $c['channel'] === 'stable' && $c['major'] === null && $http->urls === [$latestApi], 'stable: ' . json_encode($c));

    Fs::write("$root/.env.php", "<?php return ['update_channel' => 'candidates'];\n");
    $http = new FakeReleaseHttp($answers($list));
    $u = new Updater(new App($root), $http, false);
    $c = $u->check();
    check($u->channel() === 'candidates' && $http->urls === [$listApi], 'asks for the list of releases');
    check($c['version'] === "$m.91.0-rc.10" && $c['newer'] && $c['channel'] === 'candidates' && $c['url'] === "$base/v$m.91.0-rc.10/lou-$m.91.0-rc.10.zip",
        'the newest candidate, by number and not by text; no beta, draft or main build: ' . json_encode($c));
    check($c['major'] === ['version' => "$next.0.0", 'page' => "https://github.com/x/v$next.0.0"], 'a newer major version is named, not offered');
    check($u->available(), 'shown as an update');
    // once the release itself is out, it is the newest
    $c = (new Updater(new App($root), new FakeReleaseHttp($answers([$release("v$m.91.0"), ...$list])), false))->check();
    check($c['version'] === "$m.91.0" && $c['newer'], 'the release comes after its candidates');
    try {
        (new Updater(new App($root), new FakeReleaseHttp([]), false))->check();
        check(false, 'no releases');
    } catch (LouException $e) {
        contains($e->getMessage(), 'has no releases yet');
    }
});

test('update: a normal update stays in the installed major version; a new major version is named and needs a yes', function () {
    check(Updater::inReach('1.4.0', '0.19.0') && Updater::inReach('1.0.0-rc.1', '0.19.0') && !Updater::inReach('2.0.0', '0.19.0'), '0.x leads up to 1.x');
    check(Updater::inReach('1.9.0', '1.4.2') && !Updater::inReach('2.0.0', '1.4.2') && !Updater::inReach('2.0.0-rc.1', '1.4.2'), 'a 1.x install stays on 1.x');
    check(Updater::inReach('2.3.1', '2.0.0') && Updater::inReach('1.2.0', '2.0.0') && !Updater::inReach('3.0.0', '2.9.9'), 'and so on');

    [$admin, , $app] = admin_setup();
    $m = max(1, (int) App::VERSION);
    $next = $m + 1;
    $base = 'https://github.com/' . Updater::REPO . '/releases/download';
    $release = static fn (string $v): array => ['tag_name' => "v$v", 'html_url' => "https://github.com/x/v$v", 'assets' => [['name' => "lou-$v.zip", 'browser_download_url' => "$base/v$v/lou-$v.zip"]]];
    $listApi = 'https://api.github.com/repos/' . Updater::REPO . '/releases?per_page=100';
    $latestApi = 'https://api.github.com/repos/' . Updater::REPO . '/releases/latest';
    $world = fn (array $list): FakeReleaseHttp => new FakeReleaseHttp([$latestApi => ['status' => 200, 'body' => json_encode($release("$next.0.0"))], $listApi => ['status' => 200, 'body' => json_encode($list)]]);

    // the latest release is a new major version: the newest release of this install's own is the update
    $http = $world([$release("$next.0.1"), $release("$next.0.0"), $release("$m.90.1"), $release("$m.90.0")]);
    $u = new Updater($app, $http, false);
    $c = $u->check();
    check($http->urls === [$latestApi, $listApi], 'looks at the list only when the latest release is out of reach');
    check($c['version'] === "$m.90.1" && $c['newer'] && $c['url'] === "$base/v$m.90.1/lou-$m.90.1.zip" && $c['major']['version'] === "$next.0.0", json_encode($c));
    $html = ['headers' => ['accept' => 'text/html']];
    $page = $admin->handle(admin_req('GET', 'updates', [], $html))->body;
    contains($page, "Lou $m.90.1 is available.");
    contains($page, "Lou $next.0.0 is out: a new major version.");
    contains($page, 'name="allow_major"');

    // nothing newer in this major version: no update, and the new major version is still only named
    $u = new Updater($app, $world([$release("$next.0.0")]), false);
    $c = $u->check();
    check($c['version'] === App::VERSION && !$c['newer'] && $c['url'] === '' && $c['major']['version'] === "$next.0.0" && !$u->available(), json_encode($c));
    $page = $admin->handle(admin_req('GET', 'updates', [], $html))->body;
    contains($page, 'You have the latest version');
    contains($page, "Lou $next.0.0 is out: a new major version.");
    try {
        $u->download();
        check(false, 'nothing to download');
    } catch (LouException) {
    }

    // its zip is refused until someone allows it
    $zip = release_zip("$next.0.0");
    try {
        $u->apply($zip);
        check(false, 'a new major version went in unasked');
    } catch (LouException $e) {
        contains($e->getMessage(), "This zip is Lou $next.0.0, a new major version");
    }
    check(!is_file($app->varDir . '/updated.json'), 'nothing changed');
    $r = $u->apply($zip, false, false, true);
    check($r['to'] === "$next.0.0", 'allowed: installed');
});

test('update: the main channel (.env.php) follows the latest-main pre-release by build time, signed like releases', function () {
    $root = install();
    $build = '0.2.0-main.20261126101500';
    $tagApi = 'https://api.github.com/repos/' . Updater::REPO . '/releases/tags/' . Updater::MAIN_TAG;
    $asset = 'https://github.com/' . Updater::REPO . '/releases/download/' . Updater::MAIN_TAG . "/lou-$build.zip";
    $release = fn (string $v) => ['status' => 200, 'body' => json_encode(['tag_name' => Updater::MAIN_TAG, 'html_url' => 'https://github.com/x', 'prerelease' => true,
        'assets' => [['name' => "lou-$v.zip.sha256", 'browser_download_url' => "$asset.sha256"], ['name' => "lou-$v.zip", 'browser_download_url' => $asset]]])];
    $http = new FakeReleaseHttp([$tagApi => $release($build)]);

    $u = new Updater(new App($root), $http, false);
    check($u->channel() === 'stable', 'releases by default');
    Fs::write("$root/.env.php", "<?php return ['update_channel' => 'main'];\n");
    check($u->channel() === 'main', '.env.php switches to main');
    $c = $u->check();
    check($http->urls === [$tagApi], 'asks for the latest-main release, not releases/latest');
    check($c['channel'] === 'main' && $c['version'] === $build && $c['newer'] && $c['url'] === $asset, 'the build is named by its zip: ' . json_encode($c));

    check(Updater::isMainBuild($build) && !Updater::isMainBuild('0.2.0-rc.1') && !Updater::isMainBuild('0.2.0-main.1'), 'main build versions');
    check(version_compare('0.2.0', $build, '>') && version_compare('0.2.1-main.20200101000000', '0.2.0', '>'), 'the next release sorts above main builds');

    Fs::write("$root/.env.php", "<?php return ['update_channel' => 'nightly'];\n");
    try {
        $u->channel();
        check(false, 'unknown channels are refused');
    } catch (LouException $e) {
        contains($e->getMessage(), "'stable', 'candidates' or 'main'");
    }

    // applying: main builds sort below release candidates, so only the main channel lets them in without force
    $target = temp_dir() . '/lou';
    (new Deployer(dirname(__DIR__, 2)))->deploy($target);
    (new Builder(new App($target)))->build();
    $keys = Release::keyPair();
    $build = '0.0.1-main.20261126101500';   // below this process's App::VERSION, like a main build below an rc
    $signed = release_zip($build, $keys);
    $stable = new Updater(new App($target), new FakeReleaseHttp([]), $keys['public']);
    try {
        $stable->apply($signed);
        check(false, 'on the stable channel a main build is an older version');
    } catch (LouException $e) {
        contains($e->getMessage(), 'older');
    }
    Fs::write("$target/.env.php", "<?php return ['update_channel' => 'main'];\n");
    $r = $stable->apply($signed);
    check($r['to'] === $build && $r['signed'], 'main build installed, signature checked');
    $zip = new ZipArchive();
    $zip->open($signed);
    $manifest = str_replace('20261126101500', '20991231235959', (string) $zip->getFromName('lou/release.json'));
    $zip->close();
    zip_put($signed, 'lou/release.json', $manifest);
    try {
        $stable->apply($signed);
        check(false, 'a main build with a changed release.json is refused');
    } catch (LouException $e) {
        contains($e->getMessage(), 'signature');
    }
});

test('update: the main channel refuses an older main build (a replayed, genuinely signed zip), unless forced', function () {
    $target = temp_dir() . '/lou';
    (new Deployer(dirname(__DIR__, 2)))->deploy($target);
    (new Builder(new App($target)))->build();
    Fs::write("$target/.env.php", "<?php return ['update_channel' => 'main'];\n");
    $keys = Release::keyPair();
    $older = release_zip('0.5.1-main.20261201100000', $keys);
    $running = new Updater(new App($target), new FakeReleaseHttp([]), $keys['public'], '', '', '0.5.1-main.20261204120000');
    try {
        $running->apply($older);
        check(false, 'an older main build must be refused');
    } catch (LouException $e) {
        contains($e->getMessage(), 'older than the installed');
    }
    $newer = release_zip('0.5.1-main.20261205090000', $keys);
    check($running->apply($newer)['to'] === '0.5.1-main.20261205090000', 'a newer main build installs');
});

test('update: a main build of a released commit records the release, and main installs skip builds of their own commit', function () {
    $sha = str_repeat('ab12', 10);
    $zipFile = (new Release(dirname(__DIR__, 2), false))->build(temp_dir(), '0.5.1-main.20261204120000', null, false, $sha, '0.5.0');
    $zip = new ZipArchive();
    $zip->open($zipFile);
    $app = (string) $zip->getFromName('lou/src/App.php');
    $manifest = json_decode((string) $zip->getFromName('lou/release.json'), true);
    $zip->close();
    contains($app, "public const COMMIT = '$sha';", 'the commit is in the packaged App.php');
    contains($app, "public const SAME_AS_RELEASE = '0.5.0';", 'so is the release it equals');
    check($manifest['commit'] === $sha && $manifest['same_as_release'] === '0.5.0', 'and in the signed manifest: ' . json_encode($manifest));

    $plain = (new Release(dirname(__DIR__, 2), false))->build(temp_dir(), '1.90.0');
    $zip->open($plain);
    $manifest = json_decode((string) $zip->getFromName('lou/release.json'), true);
    contains((string) $zip->getFromName('lou/src/App.php'), "public const SAME_AS_RELEASE = '';", 'builds without them leave the constants empty');
    $zip->close();
    check(!isset($manifest['commit']) && !isset($manifest['same_as_release']), 'and the manifest without the keys');
    foreach ([['nope', null], [null, 'next']] as [$c, $v]) {
        try {
            (new Release(dirname(__DIR__, 2), false))->build(temp_dir(), '1.90.0', null, false, $c, $v);
            check(false, 'bad commit or release refused: ' . json_encode([$c, $v]));
        } catch (LouException $e) {
            contains($e->getMessage(), 'is not a');
        }
    }

    check(Updater::sameCommit($sha, $sha) && Updater::sameCommit(strtoupper(substr($sha, 0, 7)), $sha) && Updater::sameCommit($sha, substr($sha, 0, 12)), 'full and short ids match');
    check(!Updater::sameCommit('main', $sha) && !Updater::sameCommit($sha, '') && !Updater::sameCommit(str_repeat('cd34', 10), $sha) && !Updater::sameCommit(null, $sha), 'branch names, unknown or other commits do not');

    // the check: latest-main built from the commit this install runs is not an update; another commit is
    $root = install();
    Fs::write("$root/.env.php", "<?php return ['update_channel' => 'main'];\n");
    $build = '0.5.1-main.20261204120000';
    $tagApi = 'https://api.github.com/repos/' . Updater::REPO . '/releases/tags/' . Updater::MAIN_TAG;
    $asset = 'https://github.com/' . Updater::REPO . '/releases/download/' . Updater::MAIN_TAG . "/lou-$build.zip";
    $answer = fn (string $target) => [$tagApi => ['status' => 200, 'body' => json_encode(['tag_name' => Updater::MAIN_TAG, 'target_commitish' => $target,
        'html_url' => 'https://github.com/x', 'assets' => [['name' => "lou-$build.zip", 'browser_download_url' => $asset]]])]];
    $http = new FakeReleaseHttp($answer($sha));
    $c = (new Updater(new App($root), $http, false, $sha))->check();
    check(!$c['newer'], 'a build of the installed commit (e.g. release 0.5.0 on main) is not offered: ' . json_encode($c));
    check($http->urls === [$tagApi], 'main installs ask only for latest-main, never for a release');
    $c = (new Updater(new App($root), new FakeReleaseHttp($answer(str_repeat('cd34', 10))), false, $sha))->check();
    check($c['newer'], 'a build of a newer commit is');
});

test('admin: Updates applies an uploaded release, then the banner asks for a rebuild', function () {
    [$admin, , $app] = admin_setup();
    $admin->useUpdater(new Updater($app, new FakeReleaseHttp([]), false));
    $html = ['headers' => ['accept' => 'text/html']];
    contains($admin->handle(admin_req('GET', 'updates', [], $html))->body, 'Check for updates');
    $zip = release_zip('1.90.0');
    $r = $admin->handle(admin_req('POST', 'update-upload', [], $html, ['release' => ['tmp_name' => $zip, 'error' => UPLOAD_ERR_OK, 'name' => 'lou-1.90.0.zip']]));
    check($r->status === 303, 'redirects after updating: ' . $r->status . ' ' . strip_tags($r->body));
    contains((string) file_get_contents($app->root . '/src/App.php'), "'1.90.0'");
    contains($admin->handle(admin_req('GET', 'updates', [], $html))->body, 'Updated from');
    // this process still runs the old App class, so it sees the live build as current: fake an older build
    editJson($app->varDir . '/live.json', fn ($d) => ['lou' => '0.0.1'] + $d);
    contains($admin->handle(admin_req('GET', 'dashboard', [], $html))->body, 'Rebuild now');
    $admin->handle(admin_req('POST', 'rebuild', [], $html));
    check(!Updater::needsRebuild($app), 'rebuilt');

    check(!str_contains($admin->handle(admin_req('GET', 'updates', [], $html))->body, 'main branch'), 'no channel note on releases');
    Fs::write($app->root . '/.env.php', "<?php return ['update_channel' => 'main'];\n");
    contains($admin->handle(admin_req('GET', 'updates', [], $html))->body, '<strong>main branch</strong>', 'the main channel is shown');
    check(!str_contains($admin->handle(admin_req('GET', 'updates', [], $html))->body, 'same as release'), 'no release label on a checkout build');
    $admin->useUpdater(new Updater($app, new FakeReleaseHttp([]), false, str_repeat('ab12', 10), '0.5.0'));
    $body = $admin->handle(admin_req('GET', 'updates', [], $html))->body;
    contains($body, 'same as release 0.5.0', 'a main build of a released commit shows the release next to its version');
    contains($body, 'Built from commit ab12ab12ab12.', 'the commit is in the technical details');
    contains($body, 'never offered a release', 'and why no release is offered');

    [$editor] = admin_setup('editor');
    check($editor->handle(admin_req('GET', 'updates', [], $html))->status === 403, 'editors cannot update');
});

test('admin: unsigned release zips need the .env.php switch, a security warning and the typed version', function () {
    if (!function_exists('sodium_crypto_sign_keypair')) {
        return;
    }
    [$admin, $session, $app] = admin_setup();
    $keys = Release::keyPair();
    $admin->useUpdater(new Updater($app, new FakeReleaseHttp([]), $keys['public']));
    $html = ['headers' => ['accept' => 'text/html']];
    $upload = fn (string $zip) => $admin->handle(admin_req('POST', 'update-upload', [], $html, ['release' => ['tmp_name' => $zip, 'error' => UPLOAD_ERR_OK, 'name' => basename($zip)]]));
    $installed = fn () => is_file($app->root . '/src/App.php') ? (string) file_get_contents($app->root . '/src/App.php') : '';

    // switched off (the default): refused, with how to allow it
    $r = $upload(release_zip('1.90.1'));
    check($r->status === 200 && str_contains($r->body, 'not signed') && str_contains($r->body, 'allow_unsigned_updates'), strip_tags($r->body));
    check(!str_contains($installed(), "'1.90.1'"), 'not installed');
    check(Release::inspect(release_zip('1.90.1', Release::keyPair()), $keys['public'])['signature'] === 'invalid', 'other key = invalid');

    // switched on in .env.php: warning page, nothing installed yet
    file_put_contents($app->envFile(), "<?php return ['allow_unsigned_updates' => true];");
    $r = $upload(release_zip('1.90.1'));
    contains($r->body, 'Security warning');
    contains($r->body, '<code>1.90.1</code>');
    check(!str_contains($installed(), "'1.90.1'"), 'still not installed before confirming');
    preg_match('/name="token" value="([a-f0-9]{32})"/', $r->body, $m);
    $token = $m[1] ?? '';
    check(is_file($app->varDir . "/updates/unsigned-$token.zip"), 'zip parked');

    $confirm = fn (string $typed, string $t) => $admin->handle(admin_req('POST', 'update-unsigned', ['token' => $t, 'confirm' => $typed], $html));
    check(str_contains($confirm('yes', $token)->body, 'type the version') && !str_contains($installed(), "'1.90.1'"), 'wrong confirmation refused');
    check(str_contains($confirm('1.90.1', str_repeat('a', 32))->body, 'expired'), 'unknown token refused');
    $r = $confirm('1.90.1', $token);
    check($r->status === 303 && str_contains($installed(), "'1.90.1'"), 'installed after confirming: ' . strip_tags($r->body));
    check(!is_file($app->varDir . "/updates/unsigned-$token.zip") && $session->get('unsignedUpload') === null, 'parked zip removed');
    check(str_contains($confirm('1.90.1', $token)->body, 'expired'), 'a token works once');

    // signed zips still go straight through
    $r = $upload(release_zip('1.90.2', $keys));
    check($r->status === 303 && str_contains($installed(), "'1.90.2'"), 'signed zip installs without the warning');

    // the switch lives in .env.php only: without it, the confirm step refuses too
    $r = $upload(release_zip('1.90.3'));
    preg_match('/name="token" value="([a-f0-9]{32})"/', $r->body, $m);
    unlink($app->envFile());
    check(str_contains($confirm('1.90.3', $m[1])->body, 'not allowed') && !str_contains($installed(), "'1.90.3'"), 'switch checked again on confirm');
});

// ------------------------------------------------------------------------- installer

test('installer: needs the setup key, builds the site, creates the admin last and locks itself', function () {
    $root = unpacked_release();
    $i = new Installer($root, all_ok($root));
    check(!$i->installed() && isset($i->starters()['example']), 'example starter offered');
    check(!$i->buildsIntoDocroot("$root/public"), 'served from lou/public');

    try {
        $i->install(install_form($i, ['key' => 'AAAA-BBBB-CCCC-DDDD']), null, "$root/public");
        check(false, 'a wrong key must fail');
    } catch (LouException $e) {
        contains($e->getMessage(), 'setup key');
    }
    try {
        $i->install(install_form($i, ['admin_password2' => 'something-else']), null, "$root/public");
        check(false, 'mismatched passwords must fail');
    } catch (LouException) {
    }
    try {
        $i->install(install_form($i, ['mail_transport' => 'smtp', 'mail_host' => 'mail.example.com', 'mail_from' => '']), null, "$root/public");
        check(false, 'SMTP without a sender address must fail');
    } catch (LouException $e) {
        contains($e->getMessage(), 'sender address');
    }
    try {
        $i->install(install_form($i, ['mail_transport' => 'smtp', 'mail_host' => '']), null, "$root/public");
        check(false, 'SMTP without a server must fail');
    } catch (LouException) {
    }
    check(!is_dir("$root/site") && !$i->installed(), 'failed attempts change nothing');

    $key = $i->key();
    $r = $i->install(install_form($i, ['key' => strtolower(str_replace('-', ' ', $key)), 'mail_from' => '']), null, "$root/public");
    check($r['site'] === 'https://www.pelda.hu', 'address normalised');
    check(is_file("$root/site/config.json") && !is_file("$root/site/config.php") && is_file("$root/public/index.html") && is_file("$root/public/_app/admin.php"), 'site seeded and built');
    check(Fs::readJson("$root/var/settings.json")['endpoint_dir'] === '_app' && $r['endpoint'] === '/_app' && !is_dir("$root/public/_lou"),
        'new installs put the endpoints in a neutral folder');
    $slug = (string) (Fs::readJson("$root/var/settings.json")['admin_slug'] ?? '');
    check(App::validAdminSlug($slug) && $r['admin'] === "/_app/$slug", 'new installs get a secret admin address');
    check(!is_file("$root/public/install.php"), 'the build replaced the installer');
    check(glob("$root/var/builds/before-*") === [], 'the installer is not kept as a build to roll back to');
    check((new Users("$root/var/users.json"))->verify('bence', 'jelszo-12345') === 'admin', 'admin created');
    check(Fs::readJson("$root/var/settings.json")['base_url'] === 'https://www.pelda.hu', 'address saved');
    check((Fs::readJson("$root/var/settings.json")['plugins']['forms']['enabled'] ?? false) === true && is_file("$root/plugins/forms/plugin.json")
        && is_file("$root/public/_app/submit.php"), 'the starter site uses forms, so Forms is installed and on');
    check(!isset(Fs::readJson("$root/var/settings.json")['mail']['from']), 'log mode installs without a sender address');
    check(!is_file($i->keyFile()) && $i->installed(), 'key removed, installer locked');
    try {
        $i->install(install_form($i), null, "$root/public");
        check(false, 'second install must fail');
    } catch (LouException $e) {
        contains($e->getMessage(), 'already installed');
    }
});

test('installer: a fixed public_html gets the site built into it, the host files stay', function () {
    $root = unpacked_release();
    $docroot = dirname($root) . '/public_html';
    Fs::write("$docroot/cgi-bin/x.cgi", 'host');
    Fs::write("$docroot/index.html", 'default page');
    Fs::write("$docroot/.htaccess", "# BEGIN cPanel-generated php ini directives, do not edit\nAddHandler application/x-httpd-ea-php83 .php\n# END cPanel-generated php ini directives, do not edit\n");
    copy("$root/public/install.php", "$docroot/install.php");

    $i = new Installer($root, all_ok($root));
    check($i->buildsIntoDocroot($docroot), 'detects the fixed docroot');
    $r = $i->install(install_form($i), null, $docroot);
    $settings = Fs::readJson("$root/var/settings.json");
    check($settings['output_swap'] === 'contents' && $settings['output_dir'] === realpath($docroot), 'builds into public_html');
    check(is_file("$docroot/about-us/index.html") && is_file("$docroot/cgi-bin/x.cgi"), 'site built, host files kept');
    check(str_contains((string) file_get_contents("$docroot/index.html"), '<html'), 'the default page was replaced');
    check(glob("$root/var/replaced/*/index.html") !== [], '…and kept in var/replaced/');
    check((bool) array_filter($r['warnings'], fn ($w) => str_contains($w, 'var/replaced')), 'and reported');

    // rebuilds keep the panel block once, and drop pages Lou no longer builds
    $app = new App($root);
    Fs::removeDir("$root/site/content/pages/services");
    file_put_contents("$root/site/menu.json", '["home", "about", "contact"]');
    (new Builder($app))->build();
    (new Builder($app))->build();
    $ht = (string) file_get_contents("$docroot/.htaccess");
    check(substr_count($ht, 'AddHandler application/x-httpd-ea-php83') === 1, "panel block kept once:\n$ht");
    contains($ht, 'DirectoryIndex index.html');
    check(!is_dir("$docroot/szolgaltatasok") || is_file("$docroot/szolgaltatasok/index.html") && str_contains((string) file_get_contents("$docroot/szolgaltatasok/index.html"), 'refresh'), 'removed page is only a redirect stub');
    check(is_file("$docroot/cgi-bin/x.cgi") && is_file("$docroot/install.php"), 'foreign files survive rebuilds (the web installer deletes itself)');
    check(Requirements::passed(array_filter((new Requirements($root))->run(), fn ($c) => $c['label'] === 'output folder')), 'check accepts the contents mode');
});

test('installer: seeds site/ from an uploaded GitHub-style zip or a Lou backup', function () {
    // "Download ZIP" of a client repository: example.com-site-main/site/…, plus files that are not the site
    $zipFile = temp_dir() . '/example.com-site-main.zip';
    $zip = new ZipArchive();
    $zip->open($zipFile, ZipArchive::CREATE);
    $zip->addFromString('example.com-site-main/README.md', 'client repo');
    $zip->addFromString('example.com-site-main/lou/site/config.php', '<?php return [];');   // the submodule's example: deeper, ignored
    $zip->addFromString('example.com-site-main/lou/site/content/x', 'x');
    foreach (Fs::files(dirname(__DIR__, 2) . '/site') as $rel) {
        $zip->addFromString("example.com-site-main/site/$rel", (string) file_get_contents(dirname(__DIR__, 2) . "/site/$rel"));
    }
    $zip->close();

    $root = unpacked_release();
    $i = new Installer($root, all_ok($root));
    $i->install(install_form($i, ['starter' => 'upload']), $zipFile, "$root/public");
    check(is_file("$root/site/menu.json") && !is_file("$root/site/README.md") && !is_dir("$root/site/lou"), 'took the shallowest site folder only');
    check(is_file("$root/public/about-us/index.html"), 'built');

    // a Lou Desktop site, as the app saves it
    $desktop = temp_dir() . '/My site.lou';
    $zip->open($desktop, ZipArchive::CREATE);
    $zip->addFromString('.lou/site.json', '{"id": "0123456789abcdef"}');
    foreach (Fs::files("$root/site") as $rel) {
        $zip->addFromString("site/$rel", (string) file_get_contents("$root/site/$rel"));
    }
    $zip->close();
    check(SiteArchive::extract($desktop, temp_dir() . '/site', temp_dir())['kind'] === 'site', 'a .lou file works as it is');

    // a Lou backup brings its submissions database along
    $app = new App($root);
    (new Lou\Db\Database($app->databaseFile()))->run("INSERT INTO submissions (form, lang, data, status, created_at) VALUES ('contact', 'hu', '{}', 'ok', '2026-01-01')");
    $backup = (new Lou\Backup\Backup($app))->create();
    $root2 = unpacked_release();
    $i2 = new Installer($root2, all_ok($root2));
    $i2->install(install_form($i2, ['starter' => 'upload']), $backup, "$root2/public");
    check((int) (new PDO("sqlite:$root2/var/lou.sqlite"))->query('SELECT COUNT(*) FROM submissions')->fetchColumn() === 1, 'database restored');

    // the installer follows the restore limits of an .env.php that is already there
    $root3 = unpacked_release();
    Lou\Support\Fs::write("$root3/.env.php", "<?php return ['restore_limits' => ['files' => 1]];");
    $i3 = new Installer($root3, all_ok($root3));
    try {
        $i3->install(install_form($i3, ['starter' => 'upload']), $backup, "$root3/public");
        check(false, 'over the limit');
    } catch (LouException $e) {
        contains($e->getMessage(), 'too many files: more than 1.');
    }

    // a backup of only the pages can't seed a site
    $partial = (new Lou\Backup\Backup($app))->create(null, null, null, ['content', 'database']);
    try {
        SiteArchive::extract($partial, temp_dir() . '/site', temp_dir());
        check(false, 'partial backup refused');
    } catch (LouException $e) {
        contains($e->getMessage(), 'only part of the site');
    }

    foreach (['no site' => ['readme.txt' => 'x'], 'traversal' => ['site/config.php' => '<?php return [];', 'site/content/x' => 'x', 'site/../../evil.php' => 'x']] as $label => $entries) {
        $bad = temp_dir() . '/bad.zip';
        $zip = new ZipArchive();
        $zip->open($bad, ZipArchive::CREATE);
        foreach ($entries as $n => $d) {
            $zip->addFromString($n, $d);
        }
        $zip->close();
        $dest = temp_dir() . '/site';
        try {
            SiteArchive::extract($bad, $dest, temp_dir());
            check(false, "$label must fail");
        } catch (LouException) {
        }
        check(!is_dir($dest), "$label: nothing left behind");
    }
});

test('installer web page: cookie-bound form, strict CSP, no script; locked after installing', function () {
    $root = unpacked_release();
    $installer = new Installer($root, all_ok($root));
    $app = new InstallerApp($root, "$root/public", "$root/public/install.php", $installer);
    $get = $app->handle(new Request('GET', [], [], ['host' => 'pelda.hu']));
    check($get->status === 200, 'form shown');
    contains($get->headers['Content-Security-Policy'], "default-src 'none'");
    check(!str_contains($get->body, '<script') && !str_contains($get->body, 'style='), 'no inline script or style');
    contains($get->body, 'install-key.txt');
    check(preg_match('/<input type="email" name="mail_from"(?![^>]*required)[^>]*>/', $get->body) === 1, 'the sender address is optional (log mode needs none)');
    preg_match('/lou_install=([a-f0-9]{64})/', $get->headers['Set-Cookie'], $m);
    $token = $m[1];
    contains($get->body, 'value="' . $token . '"');
    check(str_contains($app->handle(new Request('GET', ['asset' => 'admin.css']))->body, '.install-wrap'), 'stylesheet served');
    $icon = $app->handle(new Request('GET', ['asset' => 'icon.svg']));
    check(str_starts_with($icon->body, '<svg') && $icon->headers['Content-Type'] === 'image/svg+xml', 'icon served');
    contains($get->body, '<link rel="icon" href="install.php?asset=icon.svg"', 'tab icon before the site exists');

    $post = install_form($installer) + ['_csrf' => $token];
    $noCookie = $app->handle(new Request('POST', [], $post, ['host' => 'pelda.hu']));
    check($noCookie->status === 403 && !$installer->installed(), 'no cookie, no install');
    $cross = $app->handle(new Request('POST', [], $post, ['host' => 'pelda.hu', 'cookie' => "lou_install=$token", 'origin' => 'https://evil.example']));
    check($cross->status === 403, 'cross-site post refused');
    $bad = $app->handle(new Request('POST', [], ['admin_password' => 'x'] + $post, ['host' => 'pelda.hu', 'cookie' => "a=b; lou_install=$token"]));
    check($bad->status === 422 && !str_contains($bad->body, 'jelszo-12345'), 'errors shown, passwords not echoed');
    $ok = $app->handle(new Request('POST', [], $post, ['host' => 'pelda.hu', 'cookie' => "a=b; lou_install=$token", 'origin' => 'https://pelda.hu']));
    check($ok->status === 200 && str_contains($ok->body, 'Open the admin'), 'installed: ' . strip_tags($ok->body));
    $slug = (string) Fs::readJson("$root/var/settings.json")['admin_slug'];
    contains($ok->body, "https://www.pelda.hu/_app/$slug", 'the secret admin address is shown to bookmark');
    $locked = $app->handle(new Request('GET', [], [], ['host' => 'pelda.hu']));
    check($locked->status === 404 && !str_contains($locked->body, $slug) && !str_contains($locked->body, 'admin.php'), 'locked afterwards, without saying where the admin is');
});

test('installer web page: names folders relative to Lou\'s parent folder, no absolute paths or PHP build', function () {
    $root = unpacked_release();
    $installer = new Installer($root, all_ok($root));
    $app = new InstallerApp($root, "$root/public", "$root/public/install.php", $installer);
    $get = $app->handle(new Request('GET', [], [], ['host' => 'pelda.hu']));
    contains($get->body, 'open <code>lou/var/install-key.txt</code>', 'the key file, relative');
    contains($get->body, "Lou's files: <code>lou</code>");
    check(!str_contains($get->body, dirname($root)), 'no absolute path on the page');
    check(!str_contains($get->body, PHP_VERSION) && !str_contains($get->body, PHP_BINARY), 'no PHP version or binary');
    check(!str_contains($get->body, 'ext-'), 'extensions that are there are not listed');
    contains($get->body, 'This server has everything Lou needs.');

    $token = preg_match('/lou_install=([a-f0-9]{64})/', $get->headers['Set-Cookie'], $m) ? $m[1] : '';
    $wrong = $app->handle(new Request('POST', [], ['key' => 'NOPE-NOPE'] + install_form($installer) + ['_csrf' => $token], ['host' => 'pelda.hu', 'cookie' => "lou_install=$token"]));
    check($wrong->status === 422, 'wrong key refused');
    contains($wrong->body, 'Open lou/var/install-key.txt with FTP');
    check(!str_contains($wrong->body, dirname($root)), 'no absolute path in errors');

    // a web root next to Lou's folder (cPanel's public_html)
    $html = dirname($root) . '/public_html';
    mkdir($html);
    $side = (new InstallerApp($root, $html, "$html/install.php", $installer))->handle(new Request('GET', [], [], ['host' => 'pelda.hu']));
    contains($side->body, 'this web folder: <code>public_html</code>');
    check(!str_contains($side->body, dirname($root)), 'no absolute path for the web root either');
});

test('installer web page: refuses to install when the web root holds Lou\'s folder, before writing the setup key', function () {
    $root = unpacked_release();
    $web = dirname($root);
    $app = fn (?string $webRoot) => new InstallerApp($root, "$root/public", "$root/public/install.php", new Installer($root, all_ok($root)), $webRoot);
    $post = ['admin_user' => 'a', '_csrf' => str_repeat('a', 64)];
    foreach (['its parent' => $web, 'Lou\'s folder itself' => $root, 'the file system root' => '/'] as $label => $bad) {
        foreach (['GET', 'POST'] as $method) {
            $r = $app($bad)->handle(new Request($method, [], $method === 'POST' ? $post : [], ['host' => 'example.com', 'cookie' => 'lou_install=' . str_repeat('a', 64)]));
            check($r->status === 500 && str_contains($r->body, 'inside the web root'), "$method refused: $label");
            check(!str_contains($r->body, $web), 'no absolute path');
        }
    }
    check(!is_file("$root/var/install-key.txt"), 'no setup key was written');
    foreach ([null, "$root/public", "$web/public_html", substr($root, 0, -1)] as $ok) {
        check($app($ok)->handle(new Request('GET', [], [], ['host' => 'example.com']))->status === 200, 'fine: ' . var_export($ok, true));
    }

    $script = "$root/public/install.php";
    $name = basename($root);
    $real = realpath($root);
    check(InstallerApp::webRoot($script, ['SCRIPT_NAME' => '/install.php']) === "$real/public", 'the document root is lou/public');
    check(InstallerApp::webRoot($script, ['SCRIPT_NAME' => '/public/install.php', 'DOCUMENT_ROOT' => '/srv/other']) === $real, 'the document root is lou/');
    check(InstallerApp::webRoot($script, ['SCRIPT_NAME' => "/$name/public/install.php"]) === dirname($real), 'lou/ was uploaded into the document root');
    check(InstallerApp::webRoot($script, ['SCRIPT_NAME' => '/x.php', 'DOCUMENT_ROOT' => '/']) === null, 'a document root that does not lead here says nothing');
    symlink("$root/public", "$web/site");
    check(InstallerApp::webRoot($script, ['SCRIPT_NAME' => '/site/install.php', 'DOCUMENT_ROOT' => $web]) === dirname($real), 'through a symlink');
});

test('installer: display() and redact() hide absolute paths; visitor PHP checks drop the patch version and binary', function () {
    $i = new Installer('/home/acme/lou');
    check($i->display('/home/acme/lou/var/install-key.txt') === 'lou/var/install-key.txt', 'inside Lou\'s folder');
    check($i->display('/home/acme/public_html/') === 'public_html', 'next to it');
    check($i->display('/var/www/html') === 'html', 'elsewhere: only the folder name');
    check($i->display('/home/acme/lou') === 'lou', 'the folder itself');
    $msg = $i->redact('cannot write /home/acme/lou/site/x.json or /var/www/html/a or /home/acme/other', '/var/www/html');
    check($msg === 'cannot write lou/site/x.json or html/a or other', $msg);
    check((new Installer('/lou'))->display('/lou/var/a.txt') === 'lou/var/a.txt', 'Lou at the file system root');
    check((new Installer('/lou'))->display('/srv/www') === 'www', 'and a folder elsewhere');

    $php = (new Requirements('/x', fn () => true, fn () => true, 80314, '256M'))->php(true);
    check(check_item($php, 'PHP 8.3') !== null && check_item($php, 'PHP 8.3')['detail'] === '', 'major.minor only, no binary path');
    check(check_item((new Requirements('/x', fn () => true, fn () => true, 80314))->php(), 'PHP 8.3.14') !== null, 'the CLI keeps the full version');
});

// ------------------------------------------------------------------------- site design from a zip

/** A GitHub-style zip of a client repo: <top>/site/… with $changes applied (path => contents, null = delete). */
function client_zip(string $siteDir, array $changes): string
{
    $file = temp_dir() . '/client-main.zip';
    $zip = new ZipArchive();
    $zip->open($file, ZipArchive::CREATE);
    $files = [];
    foreach (Fs::files($siteDir) as $rel) {
        $files[$rel] = (string) file_get_contents("$siteDir/$rel");
    }
    foreach ($changes as $rel => $data) {
        if ($data === null) {
            unset($files[$rel]);
        } else {
            $files[$rel] = $data;
        }
    }
    foreach ($files as $rel => $data) {
        $zip->addFromString("client-main/site/$rel", $data);
    }
    $zip->close();
    return $file;
}

test('admin: a client site zip puts template and asset changes into the draft, content stays, then publish records them', function () {
    [$admin, , $app] = admin_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    $site = $app->siteDir;
    $page = (string) file_get_contents("$site/templates/page.php");
    $zip = client_zip($site, [
        'templates/page.php'           => $page . "\n<!-- v2 -->\n",
        'assets/css/new.css'           => 'body{color:red}',
        'templates/evil.php'           => '<?php system("id"); ?>',
        'content/pages/about/hu.json'  => '{"title":"from the repo"}',
        'menu.json'                    => '["home"]',
        'assets/uploads/photo.webp'    => 'repo copy of an upload',
    ]);
    $r = $admin->handle(admin_req('POST', 'design-upload', [], $html, ['site' => ['tmp_name' => $zip, 'error' => UPLOAD_ERR_OK, 'name' => 'client-main.zip']]));
    check($r->status === 200, strip_tags($r->body));
    contains($r->body, 'The new design is in your draft');
    contains($r->body, 'templates/evil.php', 'unsafe template reported');
    $draft = draft_site($app);
    contains((string) file_get_contents("$draft/templates/page.php"), '<!-- v2 -->');
    check(is_file("$draft/assets/css/new.css") && !is_file("$draft/templates/evil.php"), 'safe files in, unsafe out');
    check(!str_contains((string) file_get_contents("$draft/content/pages/about/hu.json"), 'from the repo'), 'content untouched');
    check((string) file_get_contents("$draft/menu.json") !== '["home"]' && !is_file("$draft/assets/uploads/photo.webp"), 'menu and uploads untouched');
    check(!str_contains((string) file_get_contents("$site/templates/page.php"), 'v2'), 'nothing live yet');

    $res = submit_and_publish($admin, $app, 'design from zip');
    check($res->status === 200, strip_tags($res->body));
    contains((string) file_get_contents("$site/templates/page.php"), '<!-- v2 -->');
    $manifest = Fs::readJson($app->varDir . '/deploy-design.json');
    check(($manifest['templates/page.php'] ?? '') === sha1_file("$site/templates/page.php"), 'published files become the baseline');
    check(!is_file($app->varDir . '/deploy-design.pending.json'), 'nothing pending');

    // a later zip: a template changed on the server since is kept, untouched ones follow the zip
    file_put_contents("$site/templates/home.php", (string) file_get_contents("$site/templates/home.php") . "\n<!-- server edit -->\n");
    $zip2 = client_zip($site, ['templates/home.php' => '<?php $v->layout("layout") ?>repo', 'assets/css/new.css' => 'body{color:blue}', 'templates/evil.php' => null]);
    $r = $admin->handle(admin_req('POST', 'design-upload', [], $html, ['site' => ['tmp_name' => $zip2, 'error' => UPLOAD_ERR_OK, 'name' => 'z.zip']]));
    contains($r->body, 'Skipped');
    check(str_contains((string) file_get_contents("$draft/templates/home.php"), 'server edit'), 'server change kept');
    check((string) file_get_contents("$draft/assets/css/new.css") === 'body{color:blue}', 'unchanged-on-server asset updated');

    [$editor] = admin_setup('editor');
    check($editor->handle(admin_req('POST', 'design-upload', [], $html, ['site' => ['tmp_name' => $zip, 'error' => UPLOAD_ERR_OK, 'name' => 'z.zip']]))->status === 403, 'admins only');
});

test('design import: a rejected import does not move the baseline; an installer seeded from a zip records one', function () {
    $root = install();
    $app = new App($root);
    Fs::writeJson("$root/var/deploy-design.json", Lou\Setup\Deployer::designHashes($app->siteDir));
    $before = (string) file_get_contents("$root/var/deploy-design.json");
    $draft = Lou\Content\Workspace::draft($app, 'user:bence');
    $r = (new Lou\Setup\DesignImport($app))->toDraft(client_zip($app->siteDir, ['assets/css/site.css' => 'x{}']), $draft);
    check($r['written'] === ['assets/css/site.css'] && !$r['first'], 'one change');
    $draft->discard();
    Lou\Setup\DesignImport::confirm($app);   // someone publishes something else
    check((string) file_get_contents("$root/var/deploy-design.json") === $before, 'baseline unchanged while the import is not live');
    $r = (new Lou\Setup\DesignImport($app))->toDraft(client_zip($app->siteDir, ['assets/css/site.css' => 'x{}']), Lou\Content\Workspace::draft($app, 'user:bence'));
    check($r['written'] === ['assets/css/site.css'] && $r['skipped'] === [], 'the same zip can be imported again');

    $zipRoot = unpacked_release();
    $i = new Installer($zipRoot, all_ok($zipRoot));
    $i->install(install_form($i, ['starter' => 'upload']), client_zip(dirname(__DIR__, 2) . '/site', []), "$zipRoot/public");
    check(isset(Fs::readJson("$zipRoot/var/deploy-design.json")['templates/page.php']), 'installer records the design baseline');
});

test('update: admins get a daily background check (at most once a day, failures too) and a badge on Updates', function () {
    [$admin, , $app] = admin_setup();
    $api = 'https://api.github.com/repos/' . Updater::REPO . '/releases/latest';
    $asset = 'https://github.com/' . Updater::REPO . '/releases/download/v1.91.0/lou-1.91.0.zip';
    $down = new FakeReleaseHttp([]);   // 404: no answer
    $admin->useUpdater(new Updater($app, $down, false));
    $html = fn () => $admin->handle(admin_req('GET', 'dashboard', [], ['headers' => ['accept' => 'text/html']]))->body;
    contains($html(), ' data-update-check', 'a check is due: the page asks admin.js for one');
    check($down->urls === [], 'rendering never waits for GitHub');
    $r = $admin->handle(admin_req('POST', 'update-auto', [], ['headers' => ['accept' => 'application/json']]));
    check($r->status === 200 && json_decode($r->body, true) === ['ok' => true, 'available' => false], $r->body);
    check(count($down->urls) === 1, 'one attempt');
    $admin->handle(admin_req('POST', 'update-auto', [], ['headers' => ['accept' => 'application/json']]));
    check(count($down->urls) === 1, 'a failed check is not retried on every page');
    check(!str_contains($html(), ' data-update-check'), 'nothing due until tomorrow');

    touch($app->varDir . '/update-check.attempt', time() - Updater::AUTO_CHECK_EVERY - 1);
    $http = new FakeReleaseHttp([$api => ['status' => 200, 'body' => json_encode(['tag_name' => 'v1.91.0', 'assets' => [['name' => 'lou-1.91.0.zip', 'browser_download_url' => $asset]]])]]);
    $admin->useUpdater(new Updater($app, $http, false));
    $r = $admin->handle(admin_req('POST', 'update-auto', [], ['headers' => ['accept' => 'application/json']]));
    check(json_decode($r->body, true)['available'] === true && count($http->urls) === 1, $r->body);
    $page = $html();
    contains($page, '<a href="/_lou/admin.php?r=dashboard" aria-current="page"><span>Home</span>', 'Home is the current sub-page');
    contains($page, '<span class="count" title="Update available">1</span></a>', 'badge on Dashboard');
    contains($page, '<span>Updates</span><span class="count" title="Update available">1</span>', 'and on Updates');

    $last = Fs::readJson($app->varDir . '/update-check.json');
    Fs::writeJson($app->varDir . '/update-check.json', ['current' => '0.0.1'] + $last);
    check(!str_contains($html(), 'title="Update available"'), 'a check made before updating Lou no longer counts');

    [$editor] = admin_setup('editor');
    $page = $editor->handle(admin_req('GET', 'dashboard', [], ['headers' => ['accept' => 'text/html']]))->body;
    check(!str_contains($page, 'data-update-check') && !str_contains($page, '?r=updates'), 'editors: no check, no Updates');
    check($editor->handle(admin_req('POST', 'update-auto'))->status === 403, 'admins only');
});

test('release: notes come from this version\'s CHANGELOG.md section, which every release has', function () {
    $log = "# Changelog\n\nIntro.\n\n## 1.2.0\n\n### New\n\n- Thing\n\n## [1.1.0] - 2026-01-01\n\n- Old\n\n## 1.0.0\n";
    check(Release::notes($log, '1.2.0') === "### New\n\n- Thing\n", 'the section up to the next version');
    check(Release::notes($log, '1.1.0') === "- Old\n", 'a [version] heading with a date');
    check(Release::notes($log, '1.0.0') === null, 'an empty section is no notes');
    check(Release::notes($log, '1.2') === null && Release::notes($log, '1.2.0.1') === null, 'only the exact version');
    check(Release::notes($log, '1.99.9') === null, 'no section');
    $root = dirname(__DIR__, 2);
    if (!str_contains(App::VERSION, '-')) {
        check(Release::notes((string) file_get_contents("$root/CHANGELOG.md"), App::VERSION) !== null, 'CHANGELOG.md has a section for ' . App::VERSION);
    }
    $zip = new ZipArchive();
    $zip->open(release_zip('1.2.4'));
    check($zip->locateName('lou/CHANGELOG.md') !== false, 'the zip ships the changelog');
    check($zip->locateName('lou/LICENSE') !== false && $zip->locateName('lou/vendor-bundled/phpmailer/LICENSE') !== false, 'the zip ships Lou\'s and PHPMailer\'s licenses');
    $zip->close();
});

test('updates: the upload section links the releases page in a new tab', function () {
    [$admin] = admin_setup();
    $page = $admin->handle(admin_req('GET', 'updates', [], ['headers' => ['accept' => 'text/html']]))->body;
    contains($page, 'from the <a href="https://github.com/' . Updater::REPO . '/releases" target="_blank" rel="noopener">releases page</a> and upload it here', 'linked releases page');
    $root = install();
    editConfig($root, fn () => ['format' => 2, 'updates' => ['repo' => 'not a repo']]);
    check((new Updater(new App($root), null, false))->releasesPage() === 'https://github.com/' . Updater::REPO . '/releases', 'a bad updates.repo falls back to the default page');
});

test('update emails: after the update check, plugins still see that the page was sent', function () {
    $root = install();
    Fs::write("$root/var/settings.json", '{"update_email": "dev@example.com"}');
    touch("$root/var/update-check.attempt");   // checked just now, so nothing asks GitHub
    // PHP-FPM's function answers false when it is called a second time
    $php = 'function fastcgi_finish_request(): bool { static $n = 0; return $n++ === 0; }'
        . 'require ' . var_export(dirname(__DIR__, 2) . '/src/autoload.php', true) . ';'
        . 'Lou\Setup\UpdateNotice::afterResponse($argv[1]); echo Lou\Http\Response::finish() ? "sent" : "not sent";';
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($php) . ' ' . escapeshellarg($root) . ' 2>&1');
    check($out === 'sent', $out);
});

test('update emails: one per new version to the chosen address, tried again an hour after a failure', function () {
    ProblemLog::resetNoted();
    [$admin, $session, $app, $db] = admin_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    $updates = fn (): string => (new Lou\Admin\AdminApp(new App($app->root), $db, $session))->handle(admin_req('GET', 'updates', [], $html))->body;
    $asset = 'https://github.com/' . Updater::REPO . '/releases/download/v1.91.0/lou-1.91.0.zip';
    $http = new FakeReleaseHttp(['https://api.github.com/repos/' . Updater::REPO . '/releases/latest' => ['status' => 200, 'body' => json_encode([
        'tag_name' => 'v1.91.0', 'body' => "### New\r\n\r\n- Something good\r\n\r\n### Security\r\n\r\n- A fix", 'html_url' => 'https://github.com/' . Updater::REPO . '/releases/tag/v1.91.0',
        'assets' => [['name' => 'lou-1.91.0.zip', 'browser_download_url' => $asset]]])]]);
    $mailer = new ArrayMailer();
    $send = function (int $now) use ($app, $http, $mailer): bool {
        $app = new App($app->root);
        $integrations = new Integrations($app, Env::load($app));
        $integrations->useMailer($mailer);
        return UpdateNotice::sendDue($app, new Updater($app, $http, false), $integrations, $now);
    };
    (new Updater($app, $http, false))->check();
    $t0 = 1_800_000_000;
    check(!$send($t0) && $mailer->sent === [], 'off until there is an address');

    check($admin->handle(admin_req('POST', 'update-email', ['email' => 'not-an-address']))->status === 422, 'a bad address is refused');
    $r = $admin->handle(admin_req('POST', 'update-email', ['email' => 'dev@example.com'], $html));
    check($r->status === 303 && str_contains($r->headers['Location'], 'r=updates&saved=1'), 'saved');

    $mailer->fail = true;
    check(!$send($t0), 'the mail server is down');
    check(in_array('update-email-failed', array_column((new ProblemLog($app->root))->groups(), 'code'), true), 'noted on Site health');
    $mailer->fail = false;
    check(!$send($t0 + 60), 'no retry right away');
    check($send($t0 + UpdateNotice::RETRY), 'sent an hour later');
    $m = $mailer->sent[0];
    check($m->to === ['dev@example.com'], 'to the chosen address');
    contains($m->subject, 'Lou 1.91.0 is available, with security fixes');
    contains($m->text, 'runs ' . App::VERSION);
    contains($m->text, '- Something good');
    check(!str_contains($m->text, "\r") && !str_contains($m->text, 'admin.php') && !str_contains($m->text, $app->adminPath()), 'no admin address');
    check(!$send($t0 + 40 * 86400) && count($mailer->sent) === 1, 'once per version');

    $page = $updates();
    contains($page, 'New versions of Lou are emailed to dev@example.com.');
    contains($page, 'Last email:');

    $admin->handle(admin_req('POST', 'update-email', ['email' => 'new@example.com'], $html));
    Fs::writeJson($app->varDir . '/updated.json', ['from' => App::VERSION, 'to' => '1.91.0', 'signed' => true, 'at' => gmdate('c')]);
    check(!$send($t0 + 41 * 86400), 'not about a version that was just installed');
    unlink($app->varDir . '/updated.json');
    check($send($t0 + 41 * 86400) && $mailer->sent[1]->to === ['new@example.com'], 'a new address hears about it too');

    Fs::write($app->root . '/.env.php', "<?php return ['update_channel' => 'main'];\n");
    check(!str_contains($updates(), 'r=update-email'), 'not offered on the main channel');
    unlink($app->root . '/.env.php');
    $admin->handle(admin_req('POST', 'update-email', ['email' => ''], $html));
    check(UpdateNotice::address(new App($app->root)) === '', 'off again');
    [$editor] = admin_setup('editor');
    check($editor->handle(admin_req('POST', 'update-email', ['email' => 'x@example.com']))->status === 403, 'admins only');
});

test('update emails: which release texts mean security fixes, and long ones are cut', function () {
    foreach (["### Security\n\n- x", "### Fixed\n\n- Security: the installer refuses x"] as $yes) {
        check(UpdateNotice::fixesSecurity($yes), $yes);
    }
    foreach (["### New\n\n- **Security checks on every change.** x", "- Settings → Security has x", ''] as $no) {
        check(!UpdateNotice::fixesSecurity($no), $no);
    }
    $long = UpdateNotice::notes(str_repeat("- árvíztűrő tükörfúrógép\n", 2000));
    check(strlen($long) < 12100 && mb_check_encoding($long, 'UTF-8') && str_ends_with($long, "tükörfúrógép\n…"), 'cut at a line');
    check(UpdateNotice::notes(null) === '', 'no text');
});
