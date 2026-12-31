<?php

declare(strict_types=1);

use Lou\App;
use Lou\Bridge\McpServer;
use Lou\Bridge\SiteUpdates;
use Lou\Bridge\Tokens;
use Lou\Build\Builder;
use Lou\Build\Job;
use Lou\Content\History;
use Lou\Content\Workspace;
use Lou\Db\Database;
use Lou\LouException;
use Lou\Plugin\Plugins;
use Lou\Settings;
use Lou\Setup\Updater;
use Lou\Support\Fs;

/** Every file of a build, path => contents, without the parts that differ per build (its id). */
function job_build_files(string $dir): array
{
    $out = [];
    foreach (Fs::files($dir) as $rel) {
        if ($rel !== 'version.json') {
            $out[$rel] = (string) file_get_contents("$dir/$rel");
        }
    }
    ksort($out);
    return $out;
}

/** A job started the way the admin does, with a submitted change waiting in staging. */
function job_with_change(): array
{
    [$app, $db, $bence, $kliens] = workflow_setup();
    save_title($kliens, 'Chunked title', 'about', 'en');
    $kliens->handle(admin_req('POST', 'submit', ['summary' => 'chunk']));
    $rev = (string) Workspace::staging($app)->meta()['rev'];
    return [$app, $db, $bence, $kliens, $rev];
}

test('jobs: a build done in slices, saved between requests, gives the same files as one in one go', function () {
    $app = new App(install());
    $whole = $app->varDir . '/whole';
    $sliced = $app->varDir . '/sliced';
    (new Builder($app))->build(outDir: $whole);

    $b = new Builder($app);
    $state = $b->begin(outDir: $sliced);
    $slices = 0;
    do {
        $state = json_decode(json_encode($b->export($state)), true);   // saved to build.json between requests
        $b = new Builder($app);   // a new request: only what export() kept survives
        $done = $b->step($state, 0);   // no time left: still one page per slice
        $slices++;
    } while (!$done);
    $state = json_decode(json_encode($b->export($state)), true);
    $r = (new Builder($app))->end($state);
    check($slices === $state['total'] && $slices > 5, "one page per slice ($slices)");
    check($r['pages'] === $slices, 'all pages counted');
    $a = job_build_files($whole);
    $b = job_build_files($sliced);
    check(array_keys($a) === array_keys($b), 'the same files: ' . implode(', ', array_diff(array_keys($a), array_keys($b)) + array_diff(array_keys($b), array_keys($a))));
    foreach ($a as $rel => $body) {
        check($body === $b[$rel], "$rel differs");
    }
    check(!is_dir("$sliced.lou-tmp") && glob($app->varDir . '/*.lou-tmp*') === [], 'no temp folder left');
});

test('jobs: a publish runs over several requests; the live site changes only at the end', function () {
    [$app, $db, , , $rev] = job_with_change();
    $job = Job::start($app, Job::PUBLISH, 'kliens', ['rev' => $rev]);
    check(Job::active($app)?->id === $job->id && $job->percent() === 0, 'active, at 0 %');

    $job->run(0, $db);   // prepare: backup, staging → site/, start the build
    $job = Job::load($app, $job->id);
    check($job->step() === 'render' && $job->applied() && $job->pages()['total'] > 5, 'prepared');
    check(!Workspace::staging($app)->exists(), 'staging applied');
    check(!str_contains((string) file_get_contents($app->outputDir() . '/en/about-us/index.html'), 'Chunked title'), 'not live yet');

    $job->run(0, $db);
    $job = Job::load($app, $job->id);
    check($job->pages()['done'] === 1 && $job->percent() > 0 && $job->percent() < 90, 'one page per call with no time left');
    try {
        Job::start($app, Job::PUBLISH, 'bence');
        check(false, 'a second publish must wait');
    } catch (LouException $e) {
        contains($e->getMessage(), 'A publish is running');
    }
    try {
        (new Builder($app))->build();
        check(false, 'a live build must wait too (php lou build)');
    } catch (LouException $e) {
        contains($e->getMessage(), 'A publish is running');
    }

    $job->run(INF, $db);
    $job = Job::load($app, $job->id);
    check($job->step() === 'done' && $job->percent() === 100 && Job::active($app) === null, 'done and released');
    contains((string) file_get_contents($app->outputDir() . '/en/about-us/index.html'), 'Chunked title');
    $res = $job->result();
    check($res['applied'] !== [] && $res['safety'] !== null && $res['result']['pages'] === $job->pages()['total'], 'the result as before');
    check((int) $db->run("SELECT COUNT(*) FROM audit_log WHERE action = 'publish'")->fetchColumn() === 1, 'audited once');
    check(!is_file(dirname($app->outputDir()) . '/' . basename($app->outputDir()) . '.lou-tmp'), 'temp build gone');
});

test('jobs: Publish in the admin finishes a small site in the first request; the page shows the result', function () {
    [$app, , , $kliens] = job_with_change();
    $r = submit_and_publish($kliens, $app);
    check($r->status === 200, strip_tags($r->body));
    contains($r->body, 'Published');
    contains((string) file_get_contents($app->outputDir() . '/en/about-us/index.html'), 'Chunked title');
    check(Job::active($app) === null, 'nothing left running');
});

test('jobs: a build longer than a second shows its progress bar right away, not when it is nearly done', function () {
    [$app, , $bence] = job_with_change();
    Job::$first = Job::FIRST;
    check(Job::budget(Job::FIRST) <= 1.0 && Job::budget(Job::STEP) <= 2.0, 'short parts while someone watches');
    foreach (glob($app->siteDir . '/templates/*.php') ?: [] as $f) {
        file_put_contents($f, "<?php usleep(250000); ?>\n" . file_get_contents($f));
    }
    $t = microtime(true);
    $r = $bence->handle(admin_req('POST', 'rebuild', [], ['headers' => ['accept' => 'text/html']]));
    contains($r->body, '<progress');
    check(microtime(true) - $t < 4, 'after about a second');
    $job = Job::active($app);
    check($job !== null && $job->unfinished(), 'the page drives the rest');
    $job->cancel();
});

test('jobs: the progress page polls job-step; without JavaScript it reloads itself with the secret', function () {
    [$app, , $bence, , $rev] = job_with_change();
    $job = Job::start($app, Job::PUBLISH, 'kliens', ['rev' => $rev]);

    $page = $bence->handle(admin_req('GET', 'job', [], ['query' => ['job' => $job->id], 'headers' => ['accept' => 'text/html']]));
    check($page->status === 200, strip_tags($page->body));
    contains($page->body, 'data-job="' . $job->id . '"');
    contains($page->body, '<progress');
    contains($page->body, 'http-equiv="refresh"');
    contains($page->body, 'step=' . $job->secret());
    check(Job::load($app, $job->id)->step() === 'prepare', 'opening the page without the secret runs nothing');

    $wrong = $bence->handle(admin_req('GET', 'job', [], ['query' => ['job' => $job->id, 'step' => 'nope'], 'headers' => ['accept' => 'text/html']]));
    check($wrong->status === 200 && Job::load($app, $job->id)->step() === 'prepare', 'a wrong secret runs nothing');

    $step = body($bence->handle(admin_req('POST', 'job-step', ['job' => $job->id])));
    check($step['ok'] === true && is_int($step['percent']) && isset($step['label'], $step['done'], $step['total']), json_encode($step));
    for ($i = 0; $i < 50 && !$step['finished']; $i++) {
        $step = body($bence->handle(admin_req('POST', 'job-step', ['job' => $job->id])));
    }
    check($step['finished'] === true && $step['percent'] === 100, 'finished by polling');
    contains($step['url'], 'r=job&job=' . $job->id);
    $done = $bence->handle(admin_req('GET', 'job', [], ['query' => ['job' => $job->id], 'headers' => ['accept' => 'text/html']]));
    contains($done->body, 'Published');
    check(!str_contains($done->body, 'http-equiv="refresh"'), 'no more reloading');

    $noJs = Job::start($app, Job::REBUILD, 'bence');
    for ($i = 0; $i < 50 && Job::load($app, $noJs->id)->unfinished(); $i++) {
        $bence->handle(admin_req('GET', 'job', [], ['query' => ['job' => $noJs->id, 'step' => $noJs->secret()], 'headers' => ['accept' => 'text/html']]));
    }
    check(Job::load($app, $noJs->id)->step() === 'done', 'reloads with the secret finish it');
});

test('jobs: an abandoned publish shows as paused, blocks new ones and can be cancelled', function () {
    [$app, $db, $bence, $kliens, $rev] = job_with_change();
    $job = Job::start($app, Job::PUBLISH, 'kliens', ['rev' => $rev]);
    $job->run(0, $db);
    $job->run(0, $db);
    $file = $app->varDir . "/jobs/{$job->id}/job.json";
    editJson($file, fn ($d) => ['heartbeat' => time() - Job::PAUSED_AFTER - 5] + $d);
    check(Job::active($app)->paused(), 'paused');
    try {
        Job::start($app, Job::PUBLISH, 'bence');
        check(false, 'blocked');
    } catch (LouException $e) {
        contains($e->getMessage(), 'Continue or cancel it first');
    }

    $dash = $bence->handle(admin_req('GET', 'dashboard', [], ['headers' => ['accept' => 'text/html']]));
    contains($dash->body, 'r=job&amp;job=' . $job->id);
    contains($dash->body, 'job-cancel');

    $r = $kliens->handle(admin_req('POST', 'job-cancel', ['job' => $job->id], ['headers' => ['accept' => 'text/html']]));
    check($r->status === 303, $r->body);
    check(Job::load($app, $job->id)->step() === 'cancelled' && Job::active($app) === null, 'cancelled and released');
    check(glob(dirname($app->outputDir()) . '/*.lou-tmp*') === [], 'temp build removed');
    check(!str_contains((string) file_get_contents($app->outputDir() . '/en/about-us/index.html'), 'Chunked title'), 'the live site was not changed');
    check(Job::start($app, Job::PUBLISH, 'bence') instanceof Job, 'a new publish can start');
});

test('jobs: a failure ends the job with its error and frees the way', function () {
    [$app, $db, $bence] = workflow_setup();
    $job = Job::start($app, Job::PUBLISH, 'bence', ['rev' => 'stale']);
    // staging appears after the job was started for another revision
    Fs::ensureDir(Workspace::staging($app)->siteDir());
    $bence->handle(admin_req('POST', 'save', ['page' => 'about', 'lang' => 'en', 'field' => 'hero.title', 'type' => 'text', 'value' => 'x']));
    $bence->handle(admin_req('POST', 'submit', ['summary' => '']));
    $job->run(INF, $db);
    $job = Job::load($app, $job->id);
    check($job->step() === 'failed' && Job::active($app) === null, 'failed and released');
    contains((string) $job->error()?->getMessage(), 'The changes waiting for review changed');
    $page = $bence->handle(admin_req('GET', 'job', [], ['query' => ['job' => $job->id], 'headers' => ['accept' => 'text/html']]));
    contains($page->body, 'The changes waiting for review changed');
});

test('jobs: only an admin can watch or run a rebuild; the CLI shows, finishes and cancels jobs', function () {
    [$app, $db, $bence, $kliens] = workflow_setup();
    $job = Job::start($app, Job::REBUILD, 'bence');
    $r = $kliens->handle(admin_req('POST', 'job-step', ['job' => $job->id]));
    check($r->status >= 400 && Job::load($app, $job->id)->step() === 'prepare', 'an editor cannot run it');

    $lou = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/lou') . ' --root=' . escapeshellarg($app->root);
    contains((string) shell_exec("$lou jobs 2>&1"), 'Rebuild by bence');
    contains((string) shell_exec("$lou build 2>&1"), 'A publish is running');
    contains((string) shell_exec("$lou jobs run 2>&1"), 'Built ');
    contains((string) shell_exec("$lou jobs 2>&1"), 'No publish or rebuild is running');

    $job = Job::start($app, Job::REBUILD, 'bence');
    $job->run(0, $db);
    contains((string) shell_exec("$lou jobs cancel 2>&1"), 'Cancelled');
    check(Job::active($app) === null, 'cancelled from the CLI');
});

test('jobs: an unfinished publish is "not live yet" in history and for assistants, blocks Lou updates, and goes live with the next build', function () {
    [$app, $db, $bence, $kliens, $rev] = job_with_change();
    $job = Job::start($app, Job::PUBLISH, 'kliens', ['rev' => $rev]);
    $job->run(0, $db);   // prepare: history recorded, staging in site/
    editJson($app->varDir . "/jobs/{$job->id}/job.json", fn ($d) => ['heartbeat' => time() - Job::PAUSED_AFTER - 5] + $d);   // the page was left

    $entry = (new History($app))->all()[0];
    check(!empty($entry['pending']) && !isset($entry['build']) && !History::isLive($entry), 'recorded as pending');
    $list = (new SiteUpdates($app, $db))->list();
    check($list['updates'][0]['status'] === 'pending', 'list_site_updates says pending: ' . json_encode($list['updates'][0]));
    $u = $list['unfinished_publish'];
    check($u['what'] === 'publish' && $u['state'] === 'paused' && $u['started_by'] === ['name' => 'kliens', 'type' => 'person'], json_encode($u));
    contains($u['note'], 'Continue');

    $token = (new Tokens($app->varDir . '/tokens.json'))->create('Claude test');
    $mcp = new McpServer($app, $db);
    $info = json_decode(call_tool($mcp, $token, 'describe_site')['content'][0]['text'], true);
    check(($info['unfinished_publish']['state'] ?? '') === 'paused', 'describe_site reports it');

    $history = $bence->handle(admin_req('GET', 'history', [], ['headers' => ['accept' => 'text/html']]));
    contains($history->body, 'Not live yet');
    $one = $bence->handle(admin_req('GET', 'history-entry', [], ['query' => ['id' => $entry['id']], 'headers' => ['accept' => 'text/html']]));
    contains($one->body, 'The publish was not finished');
    contains($bence->handle(admin_req('GET', 'dashboard', [], ['headers' => ['accept' => 'text/html']]))->body, 'Not live yet');

    // Updates says why it waits, and the update itself is refused (admin and php lou update)
    $page = $bence->handle(admin_req('GET', 'updates', [], ['headers' => ['accept' => 'text/html']]));
    contains($page->body, 'Finish the publish first.');
    contains($page->body, 'r=job&amp;job=' . $job->id);
    $updater = new Updater($app, null, false);
    foreach (['download' => fn () => $updater->download(), 'apply' => fn () => $updater->apply('/nonexistent/lou.zip')] as $what => $fn) {
        try {
            $fn();
            check(false, "$what must wait for the publish");
        } catch (LouException $e) {
            contains($e->getMessage(), 'Continue or cancel it first');
        }
    }

    // cancelled: the changes stay in site/ and are still not live; the next build takes them live
    $job->cancel();
    check(!History::isLive((new History($app))->all()[0]), 'still pending after cancel');
    check((new SiteUpdates($app, $db))->list()['unfinished_publish'] === null, 'no unfinished publish now');
    check(!str_contains($bence->handle(admin_req('GET', 'updates', [], ['headers' => ['accept' => 'text/html']]))->body, 'Finish the publish first.'), 'Updates no longer waits');
    (new Builder($app))->build(outDir: $app->varDir . '/elsewhere');   // a build into another folder is not the live site
    check(!History::isLive((new History($app))->all()[0]), 'an export does not settle it');
    $r = (new Builder($app))->build();
    $entry = (new History($app))->all()[0];
    check(History::isLive($entry) && $entry['build'] === $r['id'] && isset($entry['live_at']), 'live with the next build: ' . json_encode($entry));
    check((new SiteUpdates($app, $db))->list()['updates'][0]['status'] === 'live', 'list_site_updates says live');
    contains((string) file_get_contents($app->outputDir() . '/en/about-us/index.html'), 'Chunked title');
});

test('jobs: a finished publish is live in history at once, with its build', function () {
    [$app, $db, , , $rev] = job_with_change();
    $job = Job::start($app, Job::PUBLISH, 'kliens', ['rev' => $rev]);
    $job->run(INF, $db);
    $entry = (new History($app))->all()[0];
    check(History::isLive($entry) && $entry['build'] === Job::load($app, $job->id)->result()['result']['id'], json_encode($entry));
    check((new SiteUpdates($app, $db))->list()['updates'][0]['status'] === 'live', 'live for assistants');
});

test('jobs: the progress page asks before leaving while it runs', function () {
    $js = (string) file_get_contents(dirname(__DIR__, 2) . '/stubs/_lou/admin.js');
    contains($js, "if (jobRunning) { e.preventDefault(); e.returnValue = ''; }");
    contains($js, 'if (d.finished) { jobRunning = false;');
});

test('jobs: admins can rebuild the live site by hand from Updates, not only after a Lou update', function () {
    [$app, $db, $bence, $kliens] = workflow_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    $form = '?r=rebuild" class=';

    $dash = $bence->handle(admin_req('GET', 'dashboard', [], $html))->body;
    check(!str_contains($dash, $form), 'not on the Dashboard, except in Lou Desktop, which has no Updates');

    $updates = $bence->handle(admin_req('GET', 'updates', [], $html))->body;
    contains($updates, $form);
    contains($updates, 'Rebuild the live site');
    check($kliens->handle(admin_req('GET', 'updates', [], $html))->status === 403, 'editors may not');
    contains($updates, 'id="rebuild"');
    contains($updates, 'php lou build');
    check(!str_contains($updates, 'Rebuild the site once so it uses the new version.'), 'no update prompt while the build is current');

    $live = $app->varDir . '/live.json';
    Fs::writeJson($live, ['lou' => '0.0.1'] + Fs::readJson($live));   // as if Lou was just updated
    $updates = $bence->handle(admin_req('GET', 'updates', [], $html))->body;
    contains($updates, 'Rebuild the site once so it uses the new version.');
    check(substr_count($updates, $form) === 2, 'the prompt at the top and the Rebuild section');

    $before = (string) Fs::readJson($live)['build'];
    $r = $bence->handle(admin_req('POST', 'rebuild'));
    check($r->status === 200, 'the rebuild starts');
    while (($job = Job::active($app)) !== null) {
        $job->run(Job::budget(), $db);
    }
    check(!Updater::needsRebuild($app) && (string) Fs::readJson($live)['build'] !== $before, 'a new live build with this Lou version');
    check($kliens->handle(admin_req('POST', 'rebuild'))->status >= 400, 'an editor cannot start one');
});

test('jobs: a publish that changes site/config.php builds with the new config in the same request', function () {
    [$app, $db, , , $rev] = job_with_change();
    $file = Workspace::staging($app)->siteDir() . '/config.php';
    file_put_contents($file, str_replace("'{page} | {site}'", "'{page} ~ {site}'", (string) file_get_contents($file)));
    $job = Job::start($app, Job::PUBLISH, 'kliens', ['rev' => $rev]);
    $job->run(60, $db);   // a small site: applied, built and swapped in one go
    $job = Job::load($app, $job->id);
    check(!$job->unfinished() && $job->error() === null, 'published: ' . $job->error()?->getMessage());
    contains((string) file_get_contents($app->outputDir() . '/en/about-us/index.html'), ' ~ ');
});

/** An install whose every page takes a quarter second to render, so a rebuild outlasts its first request. */
function slow_site(App $app): void
{
    Job::$first = Job::FIRST;
    foreach (glob($app->siteDir . '/templates/*.php') ?: [] as $f) {
        file_put_contents($f, "<?php usleep(250000); ?>\n" . file_get_contents($f));
    }
}

test('jobs: a settings change on a bigger site shows the progress page, then the page it was made on', function () {
    [$app, $db, $bence] = job_with_change();
    slow_site($app);
    $r = $bence->handle(admin_req('POST', 'security', ['csp' => 'off']));
    $job = Job::active($app);
    check($job !== null && $job->unfinished(), 'still building');
    check($r->status === 303 && str_ends_with((string) ($r->headers['Location'] ?? ''), '?r=job&job=' . $job->id), 'goes to the progress page');
    check((new App($app->root))->settings()['csp'] === 'off', 'the setting is saved, the build uses it');
    contains($bence->handle(admin_req('GET', 'job', [], ['query' => ['job' => $job->id], 'headers' => ['accept' => 'text/html']]))->body, '<progress');

    // another change waits for this one
    $busy = $bence->handle(admin_req('POST', 'settings', ['base_url' => 'https://example.org'], ['headers' => ['accept' => 'text/html']]));
    contains($busy->body, 'is running');
    check(((new App($app->root))->settings()['base_url'] ?? null) !== 'https://example.org', 'a refused change is not saved');

    for ($i = 0; $i < 50 && Job::load($app, $job->id)->unfinished(); $i++) {
        $bence->handle(admin_req('POST', 'job-step', ['job' => $job->id]));
    }
    $done = $bence->handle(admin_req('GET', 'job', [], ['query' => ['job' => $job->id], 'headers' => ['accept' => 'text/html']]));
    check($done->status === 303 && str_ends_with((string) $done->headers['Location'], '?r=security'), 'back to the page of the setting ');
    contains($bence->handle(admin_req('GET', 'security', [], ['headers' => ['accept' => 'text/html']]))->body, 'The security policy is off. The live site was rebuilt.');
});

test('jobs: cancelling the rebuild of a settings change takes the setting back, and only that one', function () {
    [$app, , $bence] = job_with_change();
    slow_site($app);
    $live = (string) file_get_contents($app->outputDir() . '/index.html');
    Settings::put($app, 'csp', 'report');
    $bence->handle(admin_req('POST', 'security', ['csp' => 'off']));
    $job = Job::active($app);
    Settings::put($app, 'indexnow', ['enabled' => false, 'key' => 'x']);   // someone else's change meanwhile
    $r = $bence->handle(admin_req('POST', 'job-cancel', ['job' => $job->id]));
    check(str_ends_with((string) ($r->headers['Location'] ?? ''), '?r=security'), 'back to the setting');
    $s = (new App($app->root))->settings();
    check($s['csp'] === 'report' && isset($s['indexnow']), json_encode($s));
    check(Job::active($app) === null && file_get_contents($app->outputDir() . '/index.html') === $live, 'the live site is untouched');
});

test('jobs: a settings change whose rebuild fails halfway is taken back too', function () {
    [$app, , $bence] = job_with_change();
    slow_site($app);
    $bence->handle(admin_req('POST', 'security', ['csp' => 'off']));
    $job = Job::active($app);
    foreach (glob($app->siteDir . '/templates/*.php') ?: [] as $f) {
        file_put_contents($f, "<?php throw new RuntimeException('broken'); ?>");
    }
    $bence->handle(admin_req('POST', 'job-step', ['job' => $job->id]));
    check(Job::load($app, $job->id)->step() === 'failed', 'failed');
    check(!isset((new App($app->root))->settings()['csp']), 'the setting went back');
});

test('jobs: enabling a plugin on a bigger site is a rebuild with a progress page, and cancelling it disables it again', function () {
    [$app, , $bence] = job_with_change();
    slow_site($app);
    check(Plugins::of($app)->isEnabled('forms'), 'Forms is on in the example site');
    Settings::update($app, static function (array $s): array { $s['plugins']['newsletter'] = ['enabled' => false]; return $s; });
    Plugins::installSeed($app, 'newsletter');
    Plugins::forget($app);
    $r = $bence->handle(admin_req('POST', 'plugin-enable', ['id' => 'newsletter']));
    $job = Job::active($app);
    check($job !== null && str_contains((string) $r->headers['Location'], 'r=job'), 'goes to the progress page');
    $bence->handle(admin_req('POST', 'job-cancel', ['job' => $job->id]));
    check(Settings::read($app)['plugins']['newsletter']['enabled'] === false, 'off again');
});

test('cli: a relative --root is written into the endpoint files as a full path', function () {
    $root = install();
    $lou = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/lou');
    contains((string) shell_exec('cd ' . escapeshellarg($root) . " && $lou build --root=. 2>&1"), 'Built ');
    $stub = (string) file_get_contents((new App($root))->outputDir() . '/_lou/admin.php');
    contains($stub, var_export((string) realpath($root), true), 'the web server runs this file from another folder');
    check(!str_contains($stub, "'.'"), 'no relative root: ' . $stub);
});
