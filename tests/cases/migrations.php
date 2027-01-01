<?php

declare(strict_types=1);

use Lou\App;
use Lou\Build\Builder;
use Lou\Content\History;
use Lou\Content\Workspace;
use Lou\LouException;
use Lou\Setup\Migrations;
use Lou\SiteConfig;
use Lou\Support\Fs;

test('migrations: config.php becomes config.json with the same settings, and a second run does nothing', function () {
    $root = installOld();
    $before = new App($root);
    (new Builder($before))->build(outDir: "$root/var/before");
    check(Migrations::pending("$root/site") && SiteConfig::formatIn("$root/site") === 1, 'a site with config.php is waiting');

    $changes = Migrations::migrateDir("$root/site");
    check($changes === ['added' => ['config.json'], 'modified' => [], 'deleted' => ['config.php']], json_encode($changes));
    check(!is_file("$root/site/config.php") && !Migrations::pending("$root/site"), 'moved');
    check(siteConfig($root) === siteConfig(install()), 'to what the example site ships: ' . json_encode(siteConfig($root)));
    $json = Fs::readJson("$root/site/config.json");
    check(array_key_first($json) === 'format' && $json['format'] === SiteConfig::FORMAT, 'the format number comes first');
    $after = new App($root);
    check($after->format === SiteConfig::FORMAT && $after->configNotes === [], implode(' | ', $after->configNotes));

    // form actions are named: {"type": "email", …} instead of PHP's first item without a key
    $actions = $json['forms']['contact']['actions'];
    check($actions !== [] && array_filter($actions, fn ($a) => !is_string($a['type'] ?? null) || isset($a[0])) === [], json_encode($actions));
    check(array_column($actions, 'type') === array_map(fn ($a) => $a[0], $before->config['forms']['contact']['actions']), 'the same actions in the same order');
    $same = $before->config;
    foreach ($same['forms'] as $id => $form) {
        $same['forms'][$id]['actions'] = array_map(fn ($a) => ['type' => $a[0] ?? $a['type']] + array_diff_key($a, [0 => 1]), $form['actions'] ?? []);
    }
    check($after->config == $same, 'every other setting is what it was');

    (new Builder($after))->build(outDir: "$root/var/after");
    $files = Fs::files("$root/var/before");
    check($files === Fs::files("$root/var/after"), 'the same files are built');
    foreach ($files as $rel) {
        check(file_get_contents("$root/var/before/$rel") === file_get_contents("$root/var/after/$rel"), "$rel is the same");
    }

    check(Migrations::migrateDir("$root/site") === null, 'nothing to do the second time');
    check(Migrations::run($after) === null, 'and nothing for the whole install');
});

test('migrations: settings that a data file can\'t hold are left alone, with the place named', function () {
    $root = installOld();
    $php = (string) file_get_contents("$root/site/config.php");
    file_put_contents("$root/site/config.php", str_replace('return [', "return [\n    'history' => ['made' => new DateTimeImmutable('2026-01-01')],", $php));
    try {
        Migrations::migrateDir("$root/site");
        check(false, 'should be refused');
    } catch (LouException $e) {
        contains($e->getMessage(), 'site/config.php can\'t be turned into site/config.json');
        contains($e->getMessage(), '(at history.made)');
    }
    check(is_file("$root/site/config.php") && !is_file("$root/site/config.json"), 'the site is as it was');

    // a site made by a newer Lou is refused, not guessed at
    $newer = installOld();
    unlink("$newer/site/config.php");
    file_put_contents("$newer/site/config.json", '{"format": ' . (SiteConfig::FORMAT + 1) . '}');
    check(!Migrations::pending("$newer/site") && SiteConfig::formatIn("$newer/site") === SiteConfig::FORMAT + 1, 'not older');
    try {
        Migrations::migrateDir("$newer/site");
        check(false, 'a newer format should be refused');
    } catch (LouException $e) {
        contains($e->getMessage(), 'Update Lou');
    }
});

test('migrations: the live site moves with one History entry, and drafts and changes waiting for review keep their changes', function () {
    [$app, $db, $bence, $kliens] = workflow_setup(root: installOld());
    $html = ['headers' => ['accept' => 'text/html']];
    // waiting for review: a title. In bence's draft: another title, and a setting
    save_title($kliens, 'Waiting title', 'about', 'en');
    $kliens->handle(admin_req('POST', 'submit', ['summary' => 'title']));
    save_title($bence, 'Draft title', 'contact', 'en');
    $draft = Workspace::draft($app, 'user:bence');
    $draft->write('config.php', str_replace("'{page} | {site}'", "'{page} ~ {site}'", $draft->read('config.php')));
    $stagingFiles = Workspace::staging($app)->changedFiles();
    check($draft->changedFiles() === ['config.php', 'content/pages/contact/en.json'], implode(', ', $draft->changedFiles()));

    $done = Migrations::run(new App($app->root), 'user:bence');
    check($done !== null && $done['from'] === 1 && $done['to'] === SiteConfig::FORMAT && $done['files'] === ['config.json', 'config.php'], json_encode($done));
    $live = new App($app->root);
    check($live->configFile === 'config.json' && !is_file($app->siteDir . '/config.php'), 'the live site moved');

    $entry = (new History($live))->get((string) $done['history']);
    check($entry['files'] === ['config.json' => 'added', 'config.php' => 'deleted'], json_encode($entry['files']));
    contains($entry['submissions'][0]['summary'], 'from format 1 to format ' . SiteConfig::FORMAT);
    contains($bence->handle(admin_req('GET', 'history', [], $html))->body, 'the settings are in config.json now');

    check(Workspace::staging($live)->changedFiles() === $stagingFiles, 'what waits for review is what it was: ' . implode(', ', Workspace::staging($live)->changedFiles()));
    check(Workspace::staging($live)->conflicts() === [], 'without conflicts');
    $draft = Workspace::draft($live, 'user:bence');
    check($draft->changedFiles() === ['config.json', 'content/pages/contact/en.json'], 'the draft\'s change to the settings is a change to config.json now: ' . implode(', ', $draft->changedFiles()));
    check(Fs::readJson($draft->siteDir() . '/config.json')['seo']['title_pattern'] === '{page} ~ {site}', 'with its value');
    check($draft->conflicts() === [], 'and no conflict');
    check($draft->validate() === [], implode(' | ', $draft->validate()));
});

test('migrations: the rebuild after an update moves the site, php lou migrate does the same, and a site that can\'t move is rebuilt as it is', function () {
    [$app, $db, $bence] = workflow_setup(root: installOld());
    $html = ['headers' => ['accept' => 'text/html']];
    $bence->handle(admin_req('POST', 'rebuild', [], $html));
    $live = new App($app->root);
    check($live->configFile === 'config.json' && $live->format === SiteConfig::FORMAT, 'the rebuild moved the site');
    check(is_file($live->outputDir() . '/index.html'), 'and rebuilt it');
    check(count($db->run("SELECT * FROM audit_log WHERE action = 'migrate'")->fetchAll()) === 1, 'the audit log has it');

    $cli = installOld();
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/lou') . ' migrate --root=' . escapeshellarg($cli) . ' 2>&1');
    contains($out, 'Moved the site from format 1 to format ' . SiteConfig::FORMAT . ': config.json, config.php');
    check(is_file("$cli/site/config.json") && !is_file("$cli/site/config.php"), 'moved by the command');
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/lou') . ' migrate --root=' . escapeshellarg($cli) . ' 2>&1');
    contains($out, 'Nothing to do');

    [$app2, $db2, $bence2] = workflow_setup(root: installOld("'git' => ['made' => INF],"));
    $bence2->handle(admin_req('POST', 'rebuild', [], $html));
    check(is_file($app2->siteDir . '/config.php') && !is_file($app2->siteDir . '/config.json'), 'left on config.php');
    check(is_file($app2->outputDir() . '/index.html'), 'and still rebuilt');
    contains($bence2->handle(admin_req('GET', 'site-health', [], $html))->body, 'could not be moved to the format of this Lou version');
});

test('migrations: a backup or a site zip from before config.json arrives in the current format', function () {
    [$app] = workflow_setup(root: installOld());
    $backups = new Lou\Backup\Backup($app);
    $old = $backups->create();   // made while the site had config.php
    Migrations::run(new App($app->root));
    $name = (new App($app->root))->config['name'];

    // restored for review: the only difference would be the format, so nothing waits
    $live = new App($app->root);
    $r = (new Lou\Backup\Backup($live))->restoreToStaging($old, null, null, Workspace::staging($live));
    check($r['files'] === [], 'nothing differs: ' . implode(', ', $r['files']));

    // restored in place (the command line)
    editJson($app->siteDir . '/config.json', fn ($d) => ['name' => 'Changed since'] + $d);
    (new Lou\Backup\Backup(new App($app->root)))->restore($old);
    $restored = new App($app->root);
    check($restored->configFile === 'config.json' && !is_file($app->siteDir . '/config.php'), 'the restored site is in the current format');
    check($restored->config['name'] === $name, 'with the backup\'s settings');

    // a site zip uploaded to the installer
    $zipFile = temp_dir() . '/site.zip';
    $zip = new ZipArchive();
    $zip->open($zipFile, ZipArchive::CREATE);
    foreach (Fs::files(dirname(__DIR__, 2) . '/site') as $rel) {
        $zip->addFromString("site/$rel", (string) file_get_contents(dirname(__DIR__, 2) . "/site/$rel"));
    }
    $zip->close();
    $root = unpacked_release();
    $i = new Lou\Setup\Installer($root, all_ok($root));
    $i->install(install_form($i, ['starter' => 'upload']), $zipFile, "$root/public");
    check(is_file("$root/site/config.json") && !is_file("$root/site/config.php"), 'installed in the current format');
    check(is_file("$root/public/about-us/index.html"), 'and built');
});
