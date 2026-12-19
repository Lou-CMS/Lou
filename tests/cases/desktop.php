<?php

declare(strict_types=1);

use Lou\App;
use Lou\Build\Builder;
use Lou\Build\IndexNow;
use Lou\Build\StaticExport;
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
