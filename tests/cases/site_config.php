<?php

declare(strict_types=1);

use Lou\App;
use Lou\Bridge\PathPolicy;
use Lou\Build\Builder;
use Lou\Content\ChangeList;
use Lou\Content\Site;
use Lou\LouException;
use Lou\Setup\Installer;
use Lou\Setup\SiteArchive;
use Lou\Setup\Starters;
use Lou\SiteConfig;
use Lou\Support\Fs;

/** Turns a test site's config.php into the config.json that holds the same settings. */
function config_as_json(string $root, array $extra = []): array
{
    $config = require "$root/site/config.php";
    unlink("$root/site/config.php");
    Fs::writeJson("$root/site/config.json", ['format' => SiteConfig::FORMAT] + $extra + $config);
    return $config;
}

test('site config: config.json holds the same settings as config.php did, and the site builds to the same pages', function () {
    $old = installOld();
    (new Builder(new App($old)))->build();
    check((new App($old))->format === 1 && (new App($old))->configFile === 'config.php', 'a site with config.php is format 1');

    $root = installOld();
    $config = config_as_json($root);
    check(json_decode((string) json_encode($config), true) === $config, 'the example settings are plain values that JSON keeps as they are');
    $app = new App($root);
    check($app->format === SiteConfig::FORMAT && $app->configFile === 'config.json', 'format ' . $app->format);
    check(!array_key_exists('format', $app->config), 'the format number is not a setting');
    check($app->config == (new App($old))->config, 'the same settings either way');
    check($app->configNotes === [], 'no warning: ' . implode(' | ', $app->configNotes));
    (new Builder($app))->build();
    $files = Fs::files("$old/public");
    check(count($files) > 20 && $files === Fs::files("$root/public"), 'the same files');
    foreach ($files as $rel) {
        // the endpoint stubs name their install folder
        check(str_replace($old, '', (string) file_get_contents("$old/public/$rel")) === str_replace($root, '', (string) file_get_contents("$root/public/$rel")), "$rel is the same");
    }
});

test('site config: config.json wins over a config.php left beside it, and the build says so', function () {
    $root = installOld();
    $config = require "$root/site/config.php";
    Fs::writeJson("$root/site/config.json", ['name' => 'From JSON'] + $config);
    $app = new App($root);
    check($app->config['name'] === 'From JSON' && $app->configFile === 'config.json', 'config.json counts');
    check($app->format === SiteConfig::FORMAT, 'a config.json without a format number is the first format that had one');
    contains(implode("\n", Site::load($app)->warnings()), 'config.php is ignored, the settings are in config.json');

    // the warnings about keys name the file they are in
    Fs::writeJson("$root/site/config.json", ['langauges' => ['en'], 'mcp' => ['enabled' => true]] + $config);
    $notes = implode("\n", (new App($root))->configNotes);
    contains($notes, 'config.json: unknown key "langauges" (did you mean "languages"?)');
    contains($notes, 'config.json: mcp is ignored here');
    check(((new App($root))->config['mcp']['enabled'] ?? false) !== true, 'a server setting in config.json is ignored like in config.php');
});

test('site config: a broken config.json, or one in a newer format, is refused with the reason', function () {
    $root = installOld();
    $config = config_as_json($root);
    $bad = [
        '{"name": "x",}'                                  => 'must hold the settings as an object',
        '["en", "hu"]'                                    => 'must hold the settings as an object',
        '"text"'                                          => 'must hold the settings as an object',
        '{"format": "2"}'                                 => '"format" must be a whole number',
        '{"format": 1}'                                   => '"format" must be a whole number',
        '{"format": 2.5}'                                 => '"format" must be a whole number',
        '{"format": ' . (SiteConfig::FORMAT + 1) . '}'    => 'this site is in format ' . (SiteConfig::FORMAT + 1) . ', and this version of Lou reads up to format ' . SiteConfig::FORMAT . '. Update Lou',
    ];
    foreach ($bad as $json => $why) {
        file_put_contents("$root/site/config.json", $json);
        try {
            new App($root);
            check(false, "$json should be refused");
        } catch (LouException $e) {
            contains($e->getMessage(), 'site/config.json');
            contains($e->getMessage(), $why);
        }
        contains(implode("\n", PathPolicy::checkContent('config.json', $json)), $why, 'an assistant is told the same');
    }
    file_put_contents("$root/site/config.json", '{}');
    check((new App($root))->config['languages'] === ['en'], 'an empty object is a site with the defaults');
});

test('site config: an assistant may write config.json, but no server setting in it', function () {
    PathPolicy::checkWrite('config.json');
    $root = installOld();
    $config = config_as_json($root);
    $ok = (string) file_get_contents("$root/site/config.json");
    check(PathPolicy::checkContent('config.json', $ok) === [], 'the example settings pass');
    foreach ([...App::serverOnly(), 'output_dir', 'output_swap', 'keep_builds'] as $key) {
        $problems = implode("\n", PathPolicy::checkContent('config.json', (string) json_encode([$key => 'x'] + $config)));
        contains($problems, "config.json: $key are server settings");
    }
    // a form field or a nested option with the name of a server setting is not one
    check(PathPolicy::checkContent('config.json', (string) json_encode(['forms' => ['contact' => ['fields' => ['mcp' => 'max:10']]]] + $config)) === [], 'nested names are fine');
    // other JSON files keep their own rules
    check(PathPolicy::checkContent('content/site/en.json', '["a"]') === [], 'a list is fine elsewhere');
    check(ChangeList::label('config.json') === ChangeList::label('config.php'), 'Review calls both the site settings');
});

test('site config: a site folder with config.json is a site for the installer, the starters and an uploaded zip', function () {
    $root = installOld();
    config_as_json($root);
    check((new Installer($root))->starters() === ['existing' => 'The site already in site/'], 'the installer sees the site');

    $release = temp_dir();
    Fs::copyDir("$root/site", "$release/starters/mine");
    mkdir("$release/starters/not-a-site");
    $all = Starters::all($release);
    check(array_keys($all) === ['mine'], 'a starter is a folder with a settings file: ' . implode(', ', array_keys($all)));
    check($all['mine']['name'] === (new App($root))->config['name'], 'named after its site');

    $zipFile = temp_dir() . '/site.zip';
    $zip = new ZipArchive();
    $zip->open($zipFile, ZipArchive::CREATE);
    foreach (Fs::files("$root/site") as $rel) {
        $zip->addFromString("my-site/site/$rel", (string) file_get_contents("$root/site/$rel"));
    }
    $zip->close();
    $dest = temp_dir() . '/site';
    check(SiteArchive::extract($zipFile, $dest, temp_dir())['kind'] === 'site', 'found in the zip');
    check(is_file("$dest/config.json") && is_file("$dest/menu.json"), 'and unpacked');
});

test('site config: a publish that changes config.json builds with the new settings in the same request, and config.json can\'t be deleted', function () {
    [$app, $db, , $kliens] = workflow_setup(root: installOld());
    config_as_json($app->root);
    $app = new App($app->root);
    save_title($kliens, 'Chunked title', 'about', 'en');
    $kliens->handle(admin_req('POST', 'submit', ['summary' => 'chunk']));
    $staging = Lou\Content\Workspace::staging($app);
    $rev = (string) $staging->meta()['rev'];
    check(is_file($staging->siteDir() . '/config.json') && !is_file($staging->siteDir() . '/config.php'), 'the draft has the site\'s settings file');
    editJson($staging->siteDir() . '/config.json', fn ($d) => ['seo' => ['title_pattern' => '{page} ~ {site}'] + ($d['seo'] ?? [])] + $d);
    $job = Lou\Build\Job::start($app, Lou\Build\Job::PUBLISH, 'kliens', ['rev' => $rev]);
    $job->run(60, $db);
    $job = Lou\Build\Job::load($app, $job->id);
    check(!$job->unfinished() && $job->error() === null, 'published: ' . $job->error()?->getMessage());
    contains((string) file_get_contents($app->outputDir() . '/en/about-us/index.html'), ' ~ ');

    try {
        Lou\Content\Workspace::draft($app, 'kliens')->delete('config.json');
        check(false, 'config.json should not be deletable');
    } catch (LouException $e) {
        contains($e->getMessage(), 'config.json can be changed but not deleted');
    }
});

test('site config: a draft can move the settings from config.php to config.json, and undoing that publish brings config.php back', function () {
    [$app, , $bence] = workflow_setup(root: installOld());
    $html = ['headers' => ['accept' => 'text/html']];
    $draft = Lou\Content\Workspace::draft($app, 'user:bence');
    $draft->open();
    try {
        $draft->delete('config.php');
        check(false, 'the only settings file should not be deletable');
    } catch (LouException $e) {
        contains($e->getMessage(), 'config.php can be changed but not deleted');
    }
    $config = require $app->siteDir . '/config.php';
    $draft->write('config.json', (string) json_encode(['format' => SiteConfig::FORMAT, 'name' => 'Now in JSON'] + $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $draft->delete('config.php');   // config.json holds the settings now
    try {
        $draft->delete('config.json');
        check(false, 'and now config.json is the only one');
    } catch (LouException $e) {
        contains($e->getMessage(), 'config.json can be changed but not deleted');
    }
    submit_and_publish($bence, $app, 'Settings as data');
    $live = new App($app->root);
    check($live->configFile === 'config.json' && !is_file($app->siteDir . '/config.php') && $live->config['name'] === 'Now in JSON', 'live on config.json');
    check($live->format === SiteConfig::FORMAT, 'format ' . $live->format);

    $id = (new Lou\Content\History($live))->all()[0]['id'];
    $bence->handle(admin_req('POST', 'history-undo', ['id' => $id], $html));
    $back = new App($app->root);
    check($back->configFile === 'config.php' && !is_file($app->siteDir . '/config.json'), 'config.php is back and config.json is gone');
    check($back->format === 1 && $back->config['name'] === $config['name'], 'with the settings as they were');
});
