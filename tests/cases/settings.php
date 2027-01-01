<?php

declare(strict_types=1);

use Lou\App;
use Lou\LouException;
use Lou\Settings;
use Lou\Support\Fs;

test('files: a write replaces the file in one step, keeps its permissions and leaves no temp files', function () {
    $root = install();
    $file = "$root/var/secret.json";
    Fs::writeJson($file, ['a' => 1]);
    chmod($file, 0600);
    clearstatcache();
    $inode = fileinode($file);
    Fs::writeJson($file, ['a' => 2]);
    clearstatcache();
    check(Fs::readJson($file) === ['a' => 2], 'new contents');
    check(fileinode($file) !== $inode, 'a new file took the old one\'s place (renamed over it, not rewritten)');
    if (PHP_OS_FAMILY !== 'Windows') {
        check((fileperms($file) & 0777) === 0600, sprintf('mode kept: %o', fileperms($file) & 0777));
    }
    Fs::write("$root/var/empty.txt", '');
    check(file_get_contents("$root/var/empty.txt") === '', 'empty files can be written');
    check(glob("$root/var/.*.tmp") === [], 'no temp files left');
});

test('settings: update keeps keys it does not touch, put removes with null, nothing is written when nothing changes', function () {
    $root = install();
    $app = new App($root);
    check(Settings::read($app) === [], 'no file yet');
    check(Settings::put($app, 'csp', null) === false && !is_file(Settings::file($app)), 'removing a missing key writes nothing');
    Fs::writeJson(Settings::file($app), ['base_url' => 'https://example.com', 'from_a_newer_lou' => ['x' => 1]]);
    check(Settings::put($app, 'csp', 'report') === true, 'changed');
    check(Settings::read($app) === ['base_url' => 'https://example.com', 'from_a_newer_lou' => ['x' => 1], 'csp' => 'report'], json_encode(Settings::read($app)));
    check(Settings::put($app, 'csp', 'report') === false, 'same value: no change');
    check(Settings::put($app, 'csp', null) === true && !array_key_exists('csp', Settings::read($app)), 'removed');
    check($app->settings()['base_url'] === 'https://example.com', 'App::settings() reads the same file');
});

test('settings: when the follow-up step fails, only the keys this change touched go back', function () {
    $root = install();
    $app = new App($root);
    Fs::writeJson(Settings::file($app), ['csp' => 'report', 'require_2fa' => false]);
    try {
        Settings::update($app, static function (array $s): array {
            $s['csp'] = 'off';
            $s['indexnow'] = ['enabled' => true, 'key' => 'k'];
            return $s;
        }, static function () use ($app): void {
            check(Settings::read($app)['csp'] === 'off', 'the follow-up sees the new settings');
            Settings::put($app, 'require_2fa', true);   // someone else saves meanwhile
            throw new LouException('build failed');
        });
        check(false, 'the failure goes on');
    } catch (LouException $e) {
        check($e->getMessage() === 'build failed', $e->getMessage());
    }
    check(Settings::read($app) === ['csp' => 'report', 'require_2fa' => true], json_encode(Settings::read($app)));
});

test('settings: a broken settings.json is refused, not overwritten', function () {
    $root = install();
    $app = new App($root);
    Fs::write(Settings::file($app), '{"base_url": "https://example.com",');
    try {
        Settings::put($app, 'csp', 'off');
        check(false, 'refused');
    } catch (LouException $e) {
        contains($e->getMessage(), 'Invalid JSON');
    }
    check(file_get_contents(Settings::file($app)) === '{"base_url": "https://example.com",', 'left as it was');
});

test('settings: parallel changes from several processes all survive', function () {
    if (!function_exists('proc_open')) {
        return;
    }
    $root = install();
    $app = new App($root);
    Fs::writeJson(Settings::file($app), ['base_url' => 'https://example.com']);
    $code = 'require ' . var_export(dirname(__DIR__, 2) . '/src/autoload.php', true) . ';'
        . '$app = new Lou\App(' . var_export($root, true) . ');'
        . 'for ($i = 0; $i < 25; $i++) { Lou\Settings::update($app, function (array $s) use ($i) { $s[$GLOBALS["argv"][1]] = $i; return $s; }); }';
    $procs = [];
    foreach (['p1', 'p2', 'p3', 'p4'] as $key) {
        $procs[] = proc_open([PHP_BINARY, '-r', $code, $key], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    }
    foreach ($procs as $p) {
        check(proc_close($p) === 0, 'process finished');
    }
    $s = Settings::read($app);
    foreach (['p1', 'p2', 'p3', 'p4'] as $key) {
        check(($s[$key] ?? null) === 24, "$key kept its last value: " . json_encode($s));
    }
    check($s['base_url'] === 'https://example.com', 'untouched key kept');
});

test('settings: the site\'s settings file can\'t set server settings, including ones added later', function () {
    $root = install();
    check(App::serverOnly() !== [] && array_intersect(App::serverOnly(), App::SITE_ALLOWED) === [], 'server-only and site-allowed keys are apart');
    foreach (['problems', 'update_email', 'admin_bar', 'indexnow', 'mcp', 'csp', 'admin_slug'] as $k) {
        check(in_array($k, App::serverOnly(), true), "$k is server-only");
    }
    $marker = ['set-by' => 'site/config.json'];
    editConfig($root, array_fill_keys(App::serverOnly(), $marker));
    $app = new App($root);
    foreach (App::serverOnly() as $k) {
        check(($app->config[$k] ?? null) !== $marker, "$k from site/config.json is ignored");
    }
    check(\Lou\Problems\Reporter::settings($app)['email'] === '', 'problem reports stay off');
    $notes = implode("\n", $app->configNotes);
    foreach (App::serverOnly() as $k) {
        check((bool) preg_match('/^config\.json: .*\b' . $k . '\b.* is ignored here/m', $notes), "the build says that $k is ignored");
    }
    check(!str_contains($notes, 'unknown key'), 'and it is not called unknown');

    // the server's own value still applies
    Settings::put($app, 'problems', ['email' => 'dev@example.com', 'assistant' => true]);
    check(\Lou\Problems\Reporter::settings(new App($root))['email'] === 'dev@example.com', 'var/settings.json sets it');
});

test('settings: base_url, mail and admin_language may still come from the site\'s settings file', function () {
    $root = install();
    editConfig($root, ['base_url' => 'https://site.example', 'admin_language' => 'hu']);
    $app = new App($root);
    check($app->config['base_url'] === 'https://site.example', 'base_url kept');
    check($app->config['admin_language'] === 'hu', 'admin_language kept');
    check(is_array($app->config['mail'] ?? null), 'mail kept');
});

test('settings: a key Lou does not know in the site\'s settings is a build warning that names the likely key', function () {
    $root = install();
    $app = new App($root);
    check($app->configNotes === [], 'the example site has none');
    check(!str_contains(implode("\n", Lou\Content\Site::load($app)->warnings()), 'config.'), 'so the build has no warning about it');
    foreach (glob(dirname(__DIR__, 2) . '/starters/*', GLOB_ONLYDIR) ?: [] as $starter) {
        $r = sys_get_temp_dir() . '/lou-test-' . bin2hex(random_bytes(4));
        register_shutdown_function(fn () => Fs::removeDir($r));
        Fs::copyDir($starter, "$r/site");
        check((new App($r))->configNotes === [], basename($starter) . ' starter has none');
    }

    // every key the code reads from the configuration is on the list
    $read = [];
    $src = dirname(__DIR__, 2);
    foreach ([...(glob("$src/src/{,*/,*/*/}*.php", GLOB_BRACE) ?: []), ...(glob("$src/plugins/*/{,src/}*.php", GLOB_BRACE) ?: []), ...(glob("$src/stubs/_lou/*.php") ?: [])] as $file) {
        preg_match_all('/->config\[\'([a-z_0-9]+)\'\]/', (string) file_get_contents($file), $m);
        $read += array_flip($m[1]);
    }
    check(count($read) > 20, 'found the reads');
    $known = [...array_keys((new ReflectionClassConstant(App::class, 'DEFAULTS'))->getValue()), ...App::SETTINGS, ...App::SITE_KEYS];
    check(array_diff(array_keys($read), $known) === [], 'read but not on the list: ' . implode(', ', array_diff(array_keys($read), $known)));

    $site = siteConfig($root);
    editConfig($root, fn (array $c) => ['langauges' => ['en'], 'SEO' => [], 'colour' => 'red'] + $c);
    $app = new App($root);
    check($app->configNotes === ['config.json: unknown key "langauges" (did you mean "languages"?), "SEO" (did you mean "seo"?), "colour" (Lou reads no setting by that name; a key of your own starts with "x-")'],
        'got: ' . implode(' | ', $app->configNotes));
    check(in_array($app->configNotes[0], Lou\Content\Site::load($app)->warnings(), true), 'the build lists it as a warning');
    check($app->config['languages'] === $site['languages'], 'and the site still loads with its own languages');
});

test('settings: keys inside the settings are checked too, and a key that starts with x- is the site\'s own', function () {
    $root = install();
    editConfig($root, function (array $c): array {
        $c['seo']['title_patern'] = '{page}';
        $c['mail']['form'] = 'web@example.com';
        $c['captcha']['turnstile']['sitekey'] = 'x';
        $c['forms']['contact']['feilds'] = [];
        $c['forms']['contact']['success']['pgae'] = 'thank-you';
        $c['forms']['contact']['fields']['anything'] = 'max:10';                 // a form's fields are the site's to name
        $c['forms']['contact']['actions'][] = ['type' => 'webhook', 'wbhook' => 'x'];   // actions belong to the plugins
        $c['history'] = false;                                                     // not a list of keys: nothing to look into
        $c['x-note'] = 'moved to the new office in May';
        $c['seo']['x-checked'] = '2027-01-01';
        $c['forms']['x-draft'] = ['whatever' => 1];
        return $c;
    });
    $app = new App($root);
    check($app->configNotes === ['config.json: unknown key "seo.title_patern" (did you mean "title_pattern"?), "mail.form", '
        . '"captcha.turnstile.sitekey" (did you mean "site_key"?), "forms.contact.feilds" (did you mean "fields"?), "forms.contact.success.pgae" '
        . '(Lou reads no setting by that name; a key of your own starts with "x-")'], 'got: ' . implode(' | ', $app->configNotes));
    check($app->config['x-note'] === 'moved to the new office in May', 'the site\'s own key is kept as it is');

    // the map of known keys agrees with the code that reads them
    $inside = App::SITE_KEYS_INSIDE;
    check($inside['seo'] === array_keys(Lou\Content\Seo::DEFAULTS), 'seo: the defaults\' keys');
    check(array_diff(array_keys($inside), [...App::SITE_KEYS, ...array_keys((new ReflectionClassConstant(App::class, 'DEFAULTS'))->getValue()), ...App::SITE_ALLOWED]) === [], 'only settings a site may hold');
    $src = dirname(__DIR__, 2);
    $names = fn (array $below): array => array_map(fn ($k, $v) => is_int($k) ? (string) $v : $k, array_keys($below), $below);
    $files = [...(glob("$src/src/{,*/,*/*/}*.php", GLOB_BRACE) ?: []), ...(glob("$src/plugins/*/{,src/}*.php", GLOB_BRACE) ?: []), ...(glob("$src/stubs/_lou/*.php") ?: [])];
    $found = 0;
    foreach ($files as $file) {
        $code = (string) file_get_contents($file);
        preg_match_all('/->config\[\'([a-z_0-9]+)\'\]\[\'([a-z_0-9]+)\'\]/', $code, $m, PREG_SET_ORDER);
        foreach ($m as [, $key, $sub]) {
            if (isset($inside[$key]) && !isset($inside[$key]['*'])) {
                $found++;
                check(in_array($sub, $names($inside[$key]), true), "$key.$sub is read in " . basename($file) . ' but is not on the list');
            }
        }
        // a form's own keys: $def['…'] in the plugins that handle forms, and the spam check's reads
        if (preg_match('#/plugins/(forms|form-uploads|newsletter)/#', $file) || str_contains($file, '/src/Captcha/')) {
            preg_match_all('/(?:\$def|\[\'forms\'\]\[\$formId\])\[\'([a-z_0-9]+)\'\]/', $code, $m);
            foreach (array_diff($m[1], ['type', 'label', 'options', 'choices', 'accept', 'max', 'min', 'multiple', 'ratio', 'required', 'default', 'providers', 'collection']) as $sub) {
                $found++;
                check(in_array($sub, $names($inside['forms']['*']), true), "a form's $sub is read in " . basename($file) . ' but is not on the list');
            }
        }
    }
    check($found > 20, "found the reads ($found)");

    // page files: the same prefix
    editJson("$root/site/content/pages/about/en.json", fn ($d) => $d + ['x-note' => 'check the photo', 'tempalte' => 'page']);
    $warnings = implode("\n", Lou\Content\Site::load(new App($root))->warnings());
    check(str_contains($warnings, '"tempalte"') && !str_contains($warnings, 'x-note'), 'a page\'s own x- key is not reported: ' . $warnings);
});
