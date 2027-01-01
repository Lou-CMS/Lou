<?php

declare(strict_types=1);

use Lou\Admin\AdminApp;
use Lou\Admin\ArraySession;
use Lou\App;
use Lou\Backup\Backup;
use Lou\Bridge\PathPolicy;
use Lou\Build\Builder;
use Lou\Content\Site;
use Lou\Content\ThemeOptions;
use Lou\LouException;
use Lou\Setup\Installer;
use Lou\Setup\InstallerApp;
use Lou\Setup\Starters;
use Lou\Support\Fs;
use Lou\View;

/** A fresh install root with the blog starter. */
function install_blog(): string
{
    $root = temp_dir();
    Fs::copyDir(dirname(__DIR__, 2) . '/starters/blog', "$root/site");
    check(siteConfig($root)['base_url'] === 'https://example.com', 'the starter has a placeholder address');
    editConfig($root, ['base_url' => 'https://blog.acme.test']);
    return $root;
}

function editFile(string $file, string $from, string $to): void
{
    $s = (string) file_get_contents($file);
    check(str_contains($s, $from), basename($file) . " should have $from");
    file_put_contents($file, str_replace($from, $to, $s));
}

function blog_post(string $root, string $id, string $date, array $fields = [], array $over = []): void
{
    Fs::writeJson("$root/site/content/entries/posts/$id/en.json", $over + ['slug' => $id, 'title' => "Post $id", 'fields' => $fields + ['body' => '<p>Text.</p>']]);
    Fs::writeJson("$root/site/content/entries/posts/$id/shared.json", ['fields' => ['date' => $date]]);
}

test('blog starter: builds without warnings, posts sit right under the root, no scripts, forms, images or fonts', function () {
    $root = install_blog();
    $app = new App($root);
    $r = (new Builder($app))->build();
    check($r['warnings'] === [], implode("\n", $r['warnings']));
    $out = $app->outputDir();
    $home = (string) file_get_contents("$out/index.html");
    contains($home, '<h1 class="name">');
    contains($home, '<a href="/welcome/">Welcome to your new blog</a>');
    contains($home, '<p>Three short posts to show how this looks.', 'the summary is listed');
    contains($home, '<a href="/feed.xml">Feed</a>');
    check(strpos($home, '/welcome/') < strpos($home, '/writing-a-post/'), 'newest first');
    $post = (string) file_get_contents("$out/welcome/index.html");
    check(substr_count($post, '<h1') === 1, 'one h1');
    contains($post, '<meta name="description" content="Three short posts', 'the summary is the description');
    contains($post, 'Before this: <a href="/writing-a-post/">');
    check(substr_count($post, '"item":"https://blog.acme.test/"') === 1, 'home is in the breadcrumbs once');
    contains((string) file_get_contents("$out/feed.xml"), '<summary>Three short posts');
    foreach (['index.html', 'welcome/index.html', 'about/index.html', '404.html', '503.html'] as $f) {
        $html = (string) file_get_contents("$out/$f");
        check(!preg_match('/<(script(?! type="application\/ld)|form|img|iframe)\b|style=/', $html), "$f is plain text");
        check(substr_count($html, '<link rel="stylesheet"') === 1, "$f: one stylesheet");
    }
    check(!str_contains((string) file_get_contents("$out/assets/css/site.css"), 'url('), 'the stylesheet loads nothing');
    foreach (Fs::files("$root/site") as $rel) {
        PathPolicy::checkWrite($rel);
        check(PathPolicy::checkContent($rel, (string) file_get_contents("$root/site/$rel")) === [], "assistants could have written $rel");
    }
});

test('blog starter: groups by year, pages through older posts, and stands having no posts', function () {
    $root = install_blog();
    for ($i = 1; $i <= 25; $i++) {
        blog_post($root, "old-$i", sprintf('2025-%02d-%02d', $i % 12 + 1, $i));
    }
    $app = new App($root);
    (new Builder($app))->build();
    $home = (string) file_get_contents($app->outputDir() . '/index.html');
    check(preg_match_all('/<h2>(\d+)<\/h2>/', $home, $m) === 2 && $m[1] === ['2026', '2025'], 'a heading per year');
    check(substr_count($home, '<section') === substr_count($home, '</section>') && substr_count($home, '<ul') === substr_count($home, '</ul>'), 'balanced');
    contains($home, '<a href="/page/2/" rel="next">Older posts</a>');
    contains((string) file_get_contents($app->outputDir() . '/page/2/index.html'), '<a href="/" rel="prev">Newer posts</a>');

    Fs::removeDir("$root/site/content/entries");
    (new Builder($app))->build();
    contains((string) file_get_contents($app->outputDir() . '/index.html'), 'Nothing here yet.');
});

test('collections: an entry under home has a short address; one that a page has already is refused', function () {
    $root = install_blog();
    $site = Site::load(new App($root));
    check($site->path('posts/welcome', 'en') === '/welcome/' && $site->path('about', 'en') === '/about/', $site->path('posts/welcome', 'en'));
    blog_post($root, 'clash', '2026-01-01', [], ['slug' => 'about', 'title' => 'x']);
    try {
        Site::load(new App($root));
        check(false, 'a clash must fail');
    } catch (LouException $e) {
        contains($e->getMessage(), 'Duplicate URL /about/');
        contains($e->getMessage(), 'posts/clash');
    }
});

test('collections: "summary" stands in for a missing description, must be a text field', function () {
    $root = install_blog();
    blog_post($root, 'one', '2026-01-01', ['summary' => "Two\n lines"]);
    blog_post($root, 'two', '2026-01-02', ['summary' => 'Listed'], ['description' => 'Its own']);
    $site = Site::load(new App($root));
    check($site->page('posts/one', 'en')->description === 'Two lines' && $site->page('posts/two', 'en')->description === 'Its own', 'own text wins');
    editJson("$root/site/collections/posts.json", fn (array $d) => ['summary' => 'date'] + $d);
    try {
        Site::load(new App($root));
        check(false, 'a date is no summary');
    } catch (LouException $e) {
        contains($e->getMessage(), '"summary" is the name of a text');
    }
});

test('$v->dateOf(), $v->feed(): a date from a list, the feed address in previews', function () {
    $root = install_blog();
    $app = new App($root);
    $site = Site::load($app);
    $v = new View($site, $site->page('home', 'en'));
    check($v->dateOf('2026-02-03', 'day') === 'February 3' && $v->dateOf('2026-02-03') === 'February 3, 2026' && $v->dateOf(null) === '' && $v->dateOf('2026-02-31') === '', $v->dateOf('2026-02-03', 'day'));
    check($v->feed('posts') === '/feed.xml', $v->feed('posts'));
    check((new View($site, $site->page('home', 'en'), View::MODE_PREVIEW))->feed('posts') === 'https://blog.acme.test/feed.xml', 'previews link the live feed');
});

test('theme options: defaults, choices, unknown ones ignored but kept, bad files refused', function () {
    $root = install_blog();
    $o = ThemeOptions::load("$root/site");
    check($o->chosen() === ['colours' => 'blue', 'font' => 'system', 'size' => 'normal', 'mode' => 'auto'], json_encode($o->chosen()));
    check($o->choose(['colours' => 'green', 'size' => 'normal']) === ['colours' => 'green'], 'defaults are not written');
    Fs::writeJson("$root/site/theme-options.json", ['colours' => 'green', 'font' => 'gone', 'corners' => 'round']);
    $o = ThemeOptions::load("$root/site");
    check($o->chosen()['colours'] === 'green' && $o->chosen()['font'] === 'system', 'an unknown choice falls back');
    check($o->choose(['font' => 'mono']) === ['colours' => 'green', 'corners' => 'round', 'font' => 'mono'], 'another theme\'s option is kept');
    foreach ([['colours' => 'pink'], ['corners' => 'round'], ['colours' => ['green']]] as $bad) {
        try {
            $o->choose($bad);
            check(false, 'refused: ' . json_encode($bad));
        } catch (LouException) {
        }
    }
    check(ThemeOptions::load(dirname(__DIR__, 2) . '/site')->options === [], 'a theme without options');
    foreach (['[1]', '{"colours": ["x"]}', '{"A b": "x"}', 'x'] as $bad) {
        check(PathPolicy::checkContent('theme-options.json', $bad) !== [], $bad);
    }
    foreach (['{}', '{"options": {"a": {}}}', '{"options": {"a": {"choices": ["x"]}}}', '{"options": {"a": {"choices": {"b": {"colours": ["red"]}}}}}'] as $bad) {
        check(PathPolicy::checkContent('templates/theme.json', $bad) !== [], $bad);
    }
    check(Backup::partOf('theme-options.json') === 'design', 'design in backups');

    $app = new App($root);
    (new Builder($app))->build();
    contains((string) file_get_contents($app->outputDir() . '/about/index.html'), 'data-colours="green" data-font="system"');
});

test('theme options: admins pick them in the admin, through draft and Review', function () {
    [, , $app, $db] = admin_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    $as = fn (string $user, string $role) => new AdminApp($app, $db, new ArraySession(['user' => $user, 'sv' => (new \Lou\Admin\Users($app->varDir . '/users.json'))->sessionVersion($user), 'role' => $role, 'started' => time(), 'seen' => time(), 'csrf' => 'tok']));
    $admin = $as('bence', 'admin');
    $page = $admin->handle(admin_req('GET', 'theme-options', [], $html));
    contains($page->body, 'This theme has no options.');
    check(!str_contains($page->body, '<span>Options</span>'), 'not in the menu');

    Fs::removeDir($app->siteDir);
    Fs::copyDir(dirname(__DIR__, 2) . '/starters/blog', $app->siteDir);
    $app = new App($app->root);
    $admin = $as('bence', 'admin');
    $page = $admin->handle(admin_req('GET', 'theme-options', [], $html))->body;
    contains($page, '<span>Options</span>');
    contains($page, 'name="option[colours]" value="blue" checked');
    contains($page, 'fill="#2a6138"');
    check(!str_contains($page, 'style="'), 'the CSP allows no inline styles');

    check($admin->handle(admin_req('POST', 'theme-options', ['option' => ['colours' => 'green'], '_csrf' => 'wrong'], $html))->status === 403, 'CSRF');
    $r = $admin->handle(admin_req('POST', 'theme-options', ['option' => ['colours' => 'green', 'font' => 'system', 'size' => 'normal', 'mode' => 'dark']], $html));
    check($r->status === 303, $r->body);
    check(Fs::readJson(draft_site($app) . '/theme-options.json') === ['colours' => 'green', 'mode' => 'dark'], 'in the draft');
    check(!is_file($app->siteDir . '/theme-options.json'), 'not live yet');
    contains($admin->handle(admin_req('GET', 'theme-options', [], $html))->body, 'Your draft changes the theme options.');
    contains($admin->handle(admin_req('GET', 'review', [], $html))->body, 'Theme options (colours, typography…)');
    $admin->handle(admin_req('POST', 'theme-options', ['option' => ['colours' => 'blue', 'mode' => 'auto']], $html));
    check(!is_file(draft_site($app) . '/theme-options.json'), 'back to the defaults: no file');
    contains($admin->handle(admin_req('POST', 'theme-options', ['option' => ['colours' => 'pink']], $html))->body, 'The theme has no such option');
    check(!is_file(draft_site($app) . '/theme-options.json'), 'unknown choice');
    check($as('kliens', 'editor')->handle(admin_req('GET', 'theme-options', [], $html))->status === 403, 'admins only');
});

test('blog starter: every colour scheme is readable, light and dark', function () {
    $css = (string) file_get_contents(dirname(__DIR__, 2) . '/starters/blog/assets/css/site.css');
    $lum = function (string $hex): float {
        $h = strlen($hex) === 3 ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex;
        $c = array_map(fn (string $x): float => ($v = hexdec($x) / 255) <= .03928 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4, str_split($h, 2));
        return .2126 * $c[0] + .7152 * $c[1] + .0722 * $c[2];
    };
    $n = 0;
    preg_match_all('/^(:root|\[data-colours=[a-z]+\])\{(.*?)\n\}/ms', $css, $blocks, PREG_SET_ORDER);
    foreach ($blocks as [, $name, $block]) {
        preg_match_all('/--([a-z]+):light-dark\(#([0-9a-f]+),#([0-9a-f]+)\)/', $block, $m, PREG_SET_ORDER);
        $c = array_column($m, null, 1);
        check(count($c) === 6, "$name has every colour");
        foreach ([2 => 'light', 3 => 'dark'] as $i => $mode) {
            foreach (['ink', 'muted', 'accent'] as $fg) {
                foreach (['bg', 'side'] as $bg) {
                    [$a, $b] = [$lum($c[$fg][$i]), $lum($c[$bg][$i])];
                    $ratio = (max($a, $b) + .05) / (min($a, $b) + .05);
                    check($ratio >= 4.5, sprintf('%s %s: %s on %s is %.2f', $name, $mode, $fg, $bg, $ratio));
                }
            }
        }
        $n++;
    }
    $def = ThemeOptions::load(dirname(__DIR__, 2) . '/starters/blog')->options;
    check($n === count($def['colours']['choices']), 'a block per colour scheme');
    foreach (['colours', 'font', 'size', 'mode'] as $id) {
        foreach (array_slice(array_keys($def[$id]['choices']), 1) as $choice) {
            contains($css, "[data-$id=$choice]");
        }
    }
});

test('installer: offers the company site and the blog; the blog installs without forms', function () {
    $root = unpacked_release();
    check(array_keys(Starters::all($root)) === ['example', 'blog'], 'both are in the release zip');
    check(array_keys(Starters::all(dirname(__DIR__, 2))) === ['example', 'blog'], 'and in a checkout, for Lou Desktop');
    $i = new Installer($root, all_ok($root));
    $form = (new InstallerApp($root, "$root/public", "$root/public/install.php", $i))->handle(new Lou\Http\Request('GET', [], [], ['host' => 'blog.acme.test']))->body;
    contains($form, 'value="example" checked');
    contains($form, '<strong>Blog</strong> <small>Text only');
    check(!str_contains($form, 'name="plugin_forms" value="1" checked'), 'Forms comes with the sites that use it');
    $r = $i->install(install_form($i, ['starter' => 'blog', 'base_url' => 'https://blog.acme.test']), null, "$root/public");
    check($r['warnings'] === [], implode("\n", $r['warnings']));
    check(is_file("$root/public/welcome/index.html") && !is_file("$root/public/_app/submit.php") && !is_dir("$root/plugins/forms"), 'the blog, without Forms');
});
