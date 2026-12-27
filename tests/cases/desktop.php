<?php

declare(strict_types=1);

use Lou\Admin\AdminApp;
use Lou\Admin\ArraySession;
use Lou\Admin\Desktop;
use Lou\Admin\Users;
use Lou\App;
use Lou\Build\Builder;
use Lou\Build\IndexNow;
use Lou\Build\Maintenance;
use Lou\Build\StaticExport;
use Lou\Content\Workspace;
use Lou\Db\Database;
use Lou\LouException;
use Lou\Support\Fs;

/** An install in the Lou Desktop profile ('profile' => 'desktop' in .env.php). */
function desktop_install(): string
{
    $root = install();
    Fs::write("$root/.env.php", "<?php return ['profile' => 'desktop'];\n");
    return $root;
}

/** @return list<string> the names in a zip */
function zip_names(string $file): array
{
    $zip = new ZipArchive();
    $zip->open($file);
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = (string) $zip->getNameIndex($i);
    }
    $zip->close();
    sort($names);
    return $names;
}

test('desktop: the profile is server unless .env.php says desktop; anything else is an error', function () {
    $root = install();
    check((new App($root))->profile() === 'server' && !(new App($root))->isDesktop(), 'server by default');
    check((new App(desktop_install()))->isDesktop(), 'desktop from .env.php');
    Fs::write("$root/.env.php", "<?php return ['profile' => 'laptop'];\n");
    try {
        (new App($root))->profile();
        throw new RuntimeException('an unknown profile was accepted');
    } catch (LouException $e) {
        contains($e->getMessage(), "'server' or 'desktop'");
    }
});

test('desktop: site/config.php cannot switch the profile', function () {
    $root = install();
    $cfg = file_get_contents("$root/site/config.php");
    Fs::write("$root/site/config.php", str_replace('return [', "return [\n    'profile' => 'desktop',", $cfg));
    check(!(new App($root))->isDesktop(), 'a site file must not turn a server install into a desktop one');
});

test('desktop: a live build has no PHP at all, but keeps the admin and site files', function () {
    $root = desktop_install();
    (new Builder(new App($root)))->build();
    $php = array_filter(Fs::files("$root/public"), fn ($f) => str_ends_with($f, '.php'));
    check($php === [], 'PHP files in a desktop build: ' . implode(', ', $php));
    foreach (['index.html', 'en/about-us/index.html', '404.html', '_lou/admin.js', '_lou/admin.css', '_lou/search.js', '_lou/forms.js'] as $f) {
        check(is_file("$root/public/$f"), "missing public/$f");
    }
    // a server build of the same site still has its endpoints
    $server = install();
    (new Builder(new App($server)))->build();
    check(is_file("$server/public/_lou/admin.php") && is_file("$server/public/_lou/submit.php"), 'server build keeps its endpoints');
});

test('desktop: IndexNow never pings from a computer, even when it is on', function () {
    $root = desktop_install();
    Fs::writeJson("$root/var/settings.json", ['indexnow' => ['enabled' => true, 'key' => '0123456789abcdef0123456789abcdef']]);
    $http = new FakeIndexNowHttp();
    $r = (new Builder(new App($root), $http))->build();
    check(!(new IndexNow(new App($root)))->enabled(), 'IndexNow is off on desktop');
    check($http->requests === [] && $r['indexnow'] === null, 'nothing sent');
    check(!is_file("$root/public/0123456789abcdef0123456789abcdef.txt"), 'no key file');
});

test('export: a static zip without PHP, admin files, previews or .htaccess', function () {
    $root = install();
    (new Builder(new App($root)))->build();
    Fs::write("$root/public/_lou/p/abc/index.html", '<p>a preview</p>');
    $r = (new StaticExport(new App($root)))->write("$root/public", "$root/site-export.zip");
    $names = zip_names("$root/site-export.zip");
    check($r['files'] === count($names) && $r['bytes'] > 0, 'reports what it wrote');
    foreach (['index.html', 'en/about-us/index.html', '404.html', 'en/404.html', 'sitemap.xml', 'robots.txt', 'assets/css/site.css', '_lou/search.js'] as $f) {
        check(in_array($f, $names, true), "missing $f");
    }
    check(array_filter($names, fn ($n) => str_starts_with($n, '_lou/search/') && str_ends_with($n, '.json')) !== [], 'the search index comes along');
    foreach ($names as $n) {
        check(!preg_match('/\.php$|(^|\/)\.htaccess$/', $n), "server file exported: $n");
        check(!preg_match('#^_lou/(admin|editor|rich|viewer|site-icon|p/)#', $n), "admin file exported: $n");
    }
});

test('export: .htaccess only when asked (Apache hosts), into an empty folder', function () {
    $root = install();
    (new Builder(new App($root)))->build();
    $export = new StaticExport(new App($root));
    check(in_array('.htaccess', $export->files("$root/public", true), true), '.htaccess kept with htaccess on');
    $export->write("$root/public", "$root/out");
    check(is_file("$root/out/index.html") && !is_file("$root/out/.htaccess") && !is_file("$root/out/_lou/admin.php"), 'folder export');
    try {
        $export->write("$root/public", "$root/out");
        throw new RuntimeException('exported into a folder that is not empty');
    } catch (LouException $e) {
        contains($e->getMessage(), 'not empty');
    }
});

test('export: endpoint files only when the site points to them', function () {
    $root = install();
    (new Builder(new App($root)))->build();
    Fs::write("$root/public/_lou/unused.js", 'x');
    Fs::write("$root/public/_lou/used.css", 'x');
    Fs::write("$root/public/en/index.html", file_get_contents("$root/public/en/index.html") . '<link rel="stylesheet" href="/_lou/used.css">');
    $files = (new StaticExport(new App($root)))->files("$root/public");
    check(in_array('_lou/used.css', $files, true), 'a file a page names is kept');
    check(!in_array('_lou/unused.js', $files, true), 'a file nobody names is left out');
});

test('export: refuses a folder without a build', function () {
    $root = install();
    try {
        (new StaticExport(new App($root)))->write("$root/public", "$root/x.zip");
        throw new RuntimeException('exported nothing');
    } catch (LouException $e) {
        contains($e->getMessage(), 'Build the site first');
    }
});

/** The desktop admin with an empty session, as Lou Desktop's window first opens it. */
function desktop_admin(?ArraySession $session = null): array
{
    $app = new App(desktop_install());
    (new Builder($app))->build();
    $session ??= new ArraySession([]);
    return [new AdminApp($app, new Database($app->databaseFile()), $session), $session, $app];
}

test('desktop admin: no login screen, every request is the desktop administrator', function () {
    [$admin, $session, $app] = desktop_admin();
    $r = $admin->handle(admin_req('GET', 'dashboard', [], ['headers' => ['accept' => 'text/html']]));
    check($r->status === 200, 'dashboard opens without logging in, got ' . $r->status);
    check($session->get('user') === Desktop::USER && $session->get('role') === 'admin', 'signed in as the desktop admin');
    $users = new Users($app->varDir . '/users.json');
    check($users->role(Desktop::USER) === 'admin', 'the desktop account was created');
    check(!str_contains($r->body, 'r=logout') && !str_contains($r->body, 'Signed in as'), 'no log out, no account name');
    check(!str_contains($r->body, 'Hide the admin login.'), 'no advice to hide the admin login: it is only on this computer');
    check(!str_contains($r->body, 'bridge URL'), 'the site address notice does not mention the bridge (no MCP on desktop)');
    // a POST still needs the CSRF token from the page
    $csrf = (string) $session->get('csrf');
    check(strlen($csrf) === 64, 'a CSRF token');
    $bad = $admin->handle(admin_req('POST', 'settings', ['_csrf' => 'nope']));
    check($bad->status === 403, 'wrong CSRF token refused, got ' . $bad->status);
    // days later: no idle or absolute timeout
    $session->set('seen', time() - 30 * 86400);
    $session->set('started', time() - 30 * 86400);
    check($admin->handle(admin_req('GET', 'pages', [], ['headers' => ['accept' => 'text/html']]))->status === 200, 'no timeout');
    check($session->get('csrf') === $csrf, 'same session (CSRF token kept)');
});

test('desktop admin: the internal account name is never shown', function () {
    [$admin, $session, $app] = desktop_admin();
    $html = ['headers' => ['accept' => 'text/html']];
    $admin->handle(admin_req('GET', 'dashboard', [], $html));
    $admin->handle(admin_req('POST', 'custom-css', ['css' => "body { color: #333; }\n", '_csrf' => (string) $session->get('csrf')]));
    $admin->handle(admin_req('POST', 'submit', ['summary' => 'Darker text', '_csrf' => (string) $session->get('csrf')]));
    $rev = (string) \Lou\Content\Workspace::staging($app)->meta()['rev'];
    $r = $admin->handle(admin_req('POST', 'publish', ['rev' => $rev, '_csrf' => (string) $session->get('csrf')], $html));
    check($r->status < 400, 'published: ' . $r->body);
    $dash = $admin->handle(admin_req('GET', 'dashboard', [], $html))->body;
    contains($dash, '<h1>Dashboard</h1>');
    check(!str_contains($dash, 'Hello,') && !str_contains($dash, 'Visitors see'), 'no greeting by account name, nothing about visitors');
    $history = $admin->handle(admin_req('GET', 'history', [], $html))->body;
    contains($history, 'Darker text');
    contains($history, 'by Lou Desktop');
    foreach (['dashboard' => $dash, 'history' => $history, 'profile' => $admin->handle(admin_req('GET', 'profile', [], $html))->body] as $page => $body) {
        check(preg_match('/(by|>)\s*desktop\b/', $body) === 0, "$page doesn't show the account name");
    }
});

test('desktop admin: server-only screens answer 404 and are not in the menu', function () {
    [$admin, $session] = desktop_admin();
    foreach (['login', 'users', 'security', 'mcp', 'maintenance', 'updates', 'share-links', 'email', 'spam-protection', 'assistants'] as $route) {
        $r = $admin->handle(admin_req('GET', $route, [], ['headers' => ['accept' => 'text/html']]));
        check($r->status === 404, "$route is 404, got " . $r->status);
    }
    foreach (['logout', 'password', 'maintenance', 'update', 'mcp-switch', 'user-invite', 'share'] as $route) {
        check($admin->handle(admin_req('POST', $route, ['_csrf' => (string) $session->get('csrf')]))->status === 404, "POST $route is 404");
    }
    $page = $admin->handle(admin_req('GET', 'settings', [], ['headers' => ['accept' => 'text/html']]))->body;
    foreach (['r=users', 'r=security', 'r=mcp', 'r=maintenance', 'r=updates', 'r=share-links', 'r=email', 'r=spam-protection', 'r=admin-bar', 'r=endpoint-dir'] as $link) {
        check(!str_contains($page, $link), "no $link on the settings page");
    }
    foreach (['r=pages', 'r=media', 'r=review', 'r=history', 'r=theme', 'r=backups', 'r=redirects', 'r=code', 'r=plugins', 'r=site-health'] as $link) {
        check(str_contains($page, $link), "$link is still there");
    }
    $profile = $admin->handle(admin_req('GET', 'profile', [], ['headers' => ['accept' => 'text/html']]))->body;
    check(!str_contains($profile, 'r=password') && !str_contains($profile, 'r=totp-start'), 'no password or two-step login on Profile');
    $health = $admin->handle(admin_req('GET', 'site-health', [], ['headers' => ['accept' => 'text/html']]))->body;
    check(!str_contains($health, 'r=health-reporting'), 'no report emails on Site health');
    check(str_contains($health, 'Nothing leaves this computer.') && !str_contains($health, 'this server'), 'Site health speaks of this computer, not a server');
});

test('desktop admin: no page leads to a server-only screen or offers a preview link', function () {
    [$admin, $session] = desktop_admin();
    $html = ['headers' => ['accept' => 'text/html']];
    $admin->handle(admin_req('GET', 'dashboard', [], $html));
    $admin->handle(admin_req('POST', 'custom-css', ['css' => "body { color: #333; }\n", '_csrf' => (string) $session->get('csrf')]));   // a change for Review
    $opened = [];
    foreach (array_keys((new ReflectionClass(AdminApp::class))->getConstant('ROUTES')) as $key) {
        [$method, $route] = explode(' ', $key);
        if ($method !== 'GET' || in_array($route, Desktop::SERVER_ONLY, true)) {
            continue;
        }
        $r = $admin->handle(admin_req('GET', $route, $route === 'edit' ? ['page' => 'home', 'lang' => 'en'] : [], $html));
        if ($r->status !== 200 || !str_contains($r->body, '<html')) {
            continue;   // needs an id, or is no page
        }
        $opened[] = $route;
        preg_match_all('/\?r=([a-z0-9-]+)/', $r->body, $m);
        $bad = array_values(array_unique(array_intersect($m[1], Desktop::SERVER_ONLY)));
        check($bad === [], "$route links to " . implode(', ', $bad));
        check(!str_contains($r->body, 'data-share') && !str_contains($r->body, 'id="share-box"'), "$route offers no link others can't open");
    }
    check(array_diff(['edit', 'review', 'code', 'dashboard', 'pages', 'settings', 'theme', 'site-health'], $opened) === [], 'opened: ' . implode(', ', $opened));
    contains($admin->handle(admin_req('GET', 'review', [], $html))->body, 'Publish 1 change');   // there was something to show
});

test('desktop admin: one Publish page lists every change, whoever made it, and publishes them together', function () {
    [$admin, $session, $app] = desktop_admin();
    $html = ['headers' => ['accept' => 'text/html']];
    $get = static fn (string $r): string => $admin->handle(admin_req('GET', $r, [], $html))->body;
    $post = static fn (string $r, array $p = []): \Lou\Http\Response => $admin->handle(admin_req('POST', $r, $p + ['_csrf' => (string) $session->get('csrf')], $html));
    $page = $get('review');
    contains($page, '<h1>Publish</h1>');
    contains($page, 'No new changes');
    check(!str_contains($page, 'Preview the whole site') && preg_match('/form="publish-form" disabled>Publish</', $page) === 1, 'nothing to preview or publish');

    $post('custom-css', ['css' => "body { color: #333; }\n"]);
    // an assistant's change waits on staging, as over MCP
    $llm = Workspace::draft($app, 'llm:Claude');
    $llm->open();
    $home = '/content/pages/home/en.json';
    $title = static fn (string $t): string => json_encode(['title' => $t] + json_decode((string) file_get_contents($llm->siteDir() . $home), true));
    Fs::write($llm->siteDir() . $home, $title('Robot title'));
    $files = $llm->apply();
    Workspace::staging($app)->addSubmission('llm:Claude', 'A better title', $files);
    $page = $get('review');
    contains($page, '<h2>2 changes</h2>');
    contains($page, 'Publish 2 changes');
    contains($page, 'A better title');
    check(preg_match('#<a href="[^"]*r=review" aria-current="page">.*?<span>Publish</span><span class="count" title="2 changes">2</span>#s', $page) === 1, 'the menu says Publish and counts both');
    foreach (['Review', 'Send for review', 'waiting for review', 'Your draft'] as $gone) {
        check(!str_contains(strip_tags($page), $gone), "no \"$gone\" on the page");
    }
    // the whole site with both changes, in one preview
    preg_match('#action="[^"]*r=draft-preview".*?name="path" value="/"#s', $page, $m);
    check($m !== [], 'Preview the whole site opens the home page');
    $r = $post('draft-preview', ['path' => '/']);
    check($r->status === 303 && preg_match('#/p/([^/]+)/$#', (string) $r->headers['Location'], $m) === 1, 'the preview opens');
    $dir = $app->outputDir() . '/' . trim((string) $app->config['endpoint_dir'], '/') . "/p/$m[1]";
    check(str_contains((string) file_get_contents("$dir/en/index.html"), 'Robot title') && is_file("$dir/custom.css"), 'with the changes of both');

    preg_match('/name="draft_rev" value="([^"]+)"/', $page, $d);
    preg_match('/name="rev" value="([^"]+)"/', $page, $s);
    $r = $post('publish', ['draft' => '1', 'draft_rev' => $d[1], 'rev' => $s[1], 'summary' => 'Both']);
    contains($r->body, 'The live site is updated.');
    check(str_contains((string) file_get_contents($app->siteDir . $home), 'Robot title') && is_file("$app->siteDir/custom.css"), 'both are published');

    // Undo all changes takes back everything the page lists
    $post('custom-css', ['css' => "body { color: #444; }\n"]);
    $llm->open();
    Fs::write($llm->siteDir() . $home, $title('Another title'));
    Workspace::staging($app)->addSubmission('llm:Claude', '', $llm->apply());
    contains($get('review'), '<h2>2 changes</h2>');
    $post('revert');
    contains($page = $get('review'), 'All changes were undone.');
    contains($page, 'No new changes');
});

test('desktop admin: a plugin\'s places are on the Publish page and get the site once it is published', function () {
    [, $session, $app] = desktop_admin();
    $src = plugin_fixture('places', 'LouLocal\\Places');
    Fs::write("$src/views/part.php", '<p>A part</p>');
    file_put_contents("$src/Plugin.php", str_replace('    $r->endpoint(', <<<'PHP'
    $r->publishPlaces(
            static fn (\Lou\Plugin\AdminContext $a, array $what): string => $a->render('part') . '<p id="places">' . json_encode($what) . '</p>',
            static fn (\Lou\Plugin\AdminContext $a): array => (array) ($a->req->post['places'] ?? []),
            static function (\Lou\Plugin\AdminContext $a, array $places): array { $GLOBALS['sent'][] = $places; return ['query' => 'r=history', 'message' => 'Off it goes']; },
        );
        $r->endpoint(
PHP, (string) file_get_contents("$src/Plugin.php")));
    Fs::write("$app->root/.env.php", "<?php return ['profile' => 'desktop', 'local_plugins' => true, 'app_plugins' => ['places']];\n");
    $app = new App($app->root);
    (new Lou\Plugin\Store($app))->installZip(Lou\Plugin\Package::build($src, temp_dir(), null));
    plugin_manager($app)->enable('places');
    (new Builder($app))->build();
    $admin = new AdminApp($app, new Database($app->databaseFile()), $session);
    $html = ['headers' => ['accept' => 'text/html']];
    $get = static fn (string $r): string => $admin->handle(admin_req('GET', $r, [], $html))->body;
    $post = static fn (string $r, array $p = []): \Lou\Http\Response => $admin->handle(admin_req('POST', $r, $p + ['_csrf' => (string) $session->get('csrf')], $html));
    $GLOBALS['sent'] = [];
    contains($get('review'), '<p id="places">{"changes":0,"ready":true}</p>');

    // no changes: straight to the places, without a build
    $build = file_get_contents("$app->varDir/live.json");
    $r = $post('publish', ['places' => ['a']]);
    check($r->status === 303 && str_ends_with((string) $r->headers['Location'], '?r=history') && $GLOBALS['sent'] === [['a']], 'sent at once');
    check(file_get_contents("$app->varDir/live.json") === $build, 'and not built again');
    contains($get('history'), 'Off it goes');

    // a change: published here first, then handed over, in the build's last request
    $post('custom-css', ['css' => "body { color: #333; }\n"]);
    contains($page = $get('review'), '{"changes":1,"ready":true}');
    contains($page, 'Saved to your draft.');   // the plugin's part doesn't take the notice of the page
    preg_match('/name="draft_rev" value="([^"]+)"/', $page, $d);
    $first = \Lou\Build\Job::$first;
    \Lou\Build\Job::$first = 0.0;
    try {
        $r = $post('publish', ['draft' => '1', 'draft_rev' => $d[1], 'places' => ['a', 'b']]);
    } finally {
        \Lou\Build\Job::$first = $first;
    }
    $job = \Lou\Build\Job::active($app);
    check($job !== null && count($GLOBALS['sent']) === 1, 'nothing is sent while it still builds');
    $post('job-step', ['job' => $job->id]);
    $r = $admin->handle(admin_req('GET', 'job', [], $html + ['query' => ['job' => $job->id]]));
    check($r->status === 303 && $GLOBALS['sent'] === [['a'], ['a', 'b']] && is_file("$app->siteDir/custom.css"), 'then to the ticked places');
    check($admin->handle(admin_req('GET', 'job', [], $html + ['query' => ['job' => $job->id]]))->status === 200 && count($GLOBALS['sent']) === 2, 'opening the result again sends nothing');
    unset($GLOBALS['sent']);
});

test('desktop admin: no text speaks of Review, in any language', function () {
    $keys = array_keys(require dirname(__DIR__, 2) . '/src/Admin/lang/hu.php');
    foreach (['en' => '/\bReview\b(?! \{n\} change| them)/', 'hu' => '/Jóváhagyás(?! után)/u'] as $lang => $word) {
        $desktop = \Lou\Admin\I18n::load($lang, true);
        foreach ($keys as $key) {
            check(preg_match($word, $desktop->plain($key)) === 0, "$lang: " . $desktop->plain($key));
        }
        check(\Lou\Admin\I18n::load($lang)->plain('Review') === ['en' => 'Review', 'hu' => 'Jóváhagyás'][$lang], "a server keeps its Review ($lang)");
    }
    check(\Lou\Admin\I18n::load('en', true)->js()['Review'] === 'Publish' && \Lou\Admin\I18n::load('en')->js() === [], 'the editor\'s script too');
});

test('desktop admin: the same routes stay on a server install', function () {
    [$admin] = admin_setup();
    foreach (['users', 'security', 'mcp', 'maintenance', 'updates'] as $route) {
        check($admin->handle(admin_req('GET', $route, [], ['headers' => ['accept' => 'text/html']]))->status === 200, "$route on a server");
    }
    check(!Desktop::hides(new App(install()), 'users'), 'nothing hidden on a server');
});

test('desktop admin: only PHP\'s built-in server on this computer may run it, and maintenance mode is refused', function () {
    check(Desktop::hostAllowed('cli-server', '127.0.0.1') && Desktop::hostAllowed('cli-server', '::1'), 'the app\'s own server');
    check(!Desktop::hostAllowed('fpm-fcgi', '127.0.0.1'), 'not a web server');
    check(!Desktop::hostAllowed('cli-server', '192.168.1.20'), 'not from another computer');
    $app = new App(desktop_install());
    try {
        (new Maintenance($app))->turnOn('desktop', null);
        check(false, 'maintenance should be refused');
    } catch (LouException $e) {
        check(str_contains($e->getMessage(), 'not available in Lou Desktop'), $e->getMessage());
    }
});

test('desktop admin: links to the site point to the local copy, not base_url', function () {
    $root = desktop_install();
    $cfg = require "$root/site/config.php";
    $cfg['base_url'] = 'https://www.example-shop.test';
    file_put_contents("$root/site/config.php", '<?php return ' . var_export($cfg, true) . ';');
    $app = new App($root);
    $local = new \Lou\Http\Request('GET', [], [], ['host' => '127.0.0.1:49152'], '127.0.0.1');
    check($app->siteUrl($local) === 'http://127.0.0.1:49152', 'the local server: ' . $app->siteUrl($local));
    check($app->siteUrl() === 'https://www.example-shop.test', 'without a request, base_url');
    Fs::write("$root/.env.php", "<?php return [];\n");
    check((new App($root))->siteUrl($local) === 'https://www.example-shop.test', 'server installs keep base_url');
    Fs::write("$root/.env.php", "<?php return ['profile' => 'desktop'];\n");
    $app = new App($root);
    (new Builder($app))->build();
    $page = (new AdminApp($app, new Database($app->databaseFile()), new ArraySession([])))
        ->handle(new \Lou\Http\Request('GET', ['r' => 'dashboard'], [], ['host' => '127.0.0.1:49152', 'accept' => 'text/html'], '127.0.0.1'))->body;
    contains($page, 'class="topbar-site" href="http://127.0.0.1:49152/"');
});

test('desktop admin: the top bar links to the local copy and to the published site', function () {
    [, $session, $app] = desktop_admin();
    $bar = static function (string $base) use ($app, $session): string {
        $cfg = require "$app->root/site/config.php";
        file_put_contents("$app->root/site/config.php", '<?php return ' . var_export(['base_url' => $base] + $cfg, true) . ';');
        $a = new App($app->root);
        return (new AdminApp($a, new Database($a->databaseFile()), $session))
            ->handle(new \Lou\Http\Request('GET', ['r' => 'dashboard'], [], ['host' => '127.0.0.1:49152', 'accept' => 'text/html'], '127.0.0.1'))->body;
    };
    $page = $bar('https://example.com');
    contains($page, 'Local copy <svg');
    check(substr_count($page, 'class="topbar-site"') === 1, 'no second link while the site has no address');
    $page = $bar('https://www.example-shop.test');
    contains($page, 'class="topbar-site" href="http://127.0.0.1:49152/"');
    contains($page, 'class="topbar-site" href="https://www.example-shop.test/"');
    contains($page, '<span class="topbar-url">www.example-shop.test</span>');

    // a plugin that knows where the site was published to
    $src = plugin_fixture('address', 'LouLocal\\Address');
    file_put_contents("$src/Plugin.php", str_replace('    $r->endpoint(', "    \$r->publishedAt(static fn (\\Lou\\Plugin\\AdminContext \$a): ?string => (\$GLOBALS['published_at'])());\n    \$r->endpoint(", (string) file_get_contents("$src/Plugin.php")));
    Fs::write("$app->root/.env.php", "<?php return ['profile' => 'desktop', 'local_plugins' => true, 'app_plugins' => ['address']];\n");
    $GLOBALS['published_at'] = static fn (): ?string => null;
    $a = new App($app->root);
    (new Lou\Plugin\Store($a))->installZip(Lou\Plugin\Package::build($src, temp_dir(), null));
    plugin_manager($a)->enable('address');
    $answers = [
        ['https://acme.github.io/site/', static fn (): ?string => 'https://acme.github.io/site/'],
        ['https://www.example-shop.test/', static fn (): ?string => null],
        ['https://www.example-shop.test/', static fn (): ?string => 'javascript:alert(1)'],
        ['https://www.example-shop.test/', static fn (): ?string => throw new RuntimeException('broken')],
    ];
    foreach ($answers as [$href, $answer]) {
        $GLOBALS['published_at'] = $answer;
        contains($bar('https://www.example-shop.test'), 'class="topbar-site" href="' . $href . '"');
    }
});

test('Fs::files: relative paths with / between folders, whatever the folder argument ends with', function () {
    $dir = sys_get_temp_dir() . '/lou-fs-' . bin2hex(random_bytes(4));
    Fs::write("$dir/a/b/c.txt", 'x');
    Fs::write("$dir/top.txt", 'y');
    check(Fs::files($dir) === ['a/b/c.txt', 'top.txt'], 'relative, sorted, / between folders');
    check(Fs::files("$dir/") === ['a/b/c.txt', 'top.txt'], 'a trailing slash on the folder changes nothing');
    Fs::removeDir($dir);
});

test('desktop admin: the app\'s own plugins say so and can\'t be disabled or removed', function () {
    [$admin, $session, $app] = desktop_admin();
    $zip = Lou\Plugin\Package::build(plugin_fixture(), temp_dir(), null);
    Fs::write("$app->root/.env.php", "<?php return ['profile' => 'desktop', 'local_plugins' => true, 'app_plugins' => ['hello']];\n");
    $app = new App($app->root);
    (new Lou\Plugin\Store($app))->installZip($zip);
    plugin_manager($app)->enable('hello');
    $admin = new AdminApp($app, new Database($app->databaseFile()), $session);
    check(Lou\Plugin\Plugins::of($app)->partOfApp('hello'), 'named in app_plugins');
    $page = $admin->handle(admin_req('GET', 'plugins', [], ['headers' => ['accept' => 'text/html']]))->body;
    contains($page, 'Part of Lou Desktop');
    check(!str_contains($page, 'Not from Lou'), 'not called a plugin from someone else');
    check(!str_contains($page, 'Local plugins are allowed on this server.'), 'no server warning on desktop');
    check(!preg_match('/plugin-disable"[^>]*>[^<]*<input[^>]*>\s*<input type="hidden" name="id" value="hello"/', $page), 'no Disable button for it');
    check(str_contains($page, 'value="forms"'), 'other plugins keep theirs');
    contains($page, 'disabled aria-describedby="app-plugin-hello"');
    contains($page, 'Lou Desktop needs it to work.');
    $csrf = (string) $session->get('csrf');
    $r = $admin->handle(admin_req('POST', 'plugin-disable', ['_csrf' => $csrf, 'id' => 'hello'], ['headers' => ['accept' => 'text/html']]));
    contains($r->body, 'part of Lou Desktop');
    check(Lou\Plugin\Plugins::of(new App($app->root))->isEnabled('hello'), 'still enabled');
    $r = $admin->handle(admin_req('POST', 'plugin-remove', ['_csrf' => $csrf, 'id' => 'hello', 'data' => 'keep'], ['headers' => ['accept' => 'text/html']]));
    check(is_dir("$app->root/local-plugins/hello"), 'not removed');

    // the same list on a server install means nothing: only the desktop profile has app plugins
    $server = install();
    Fs::write("$server/.env.php", "<?php return ['local_plugins' => true, 'app_plugins' => ['hello']];\n");
    (new Lou\Plugin\Store(new App($server)))->installZip($zip);
    check(!Lou\Plugin\Plugins::of(new App($server))->partOfApp('hello'), 'not on a server');
});
