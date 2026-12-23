<?php

declare(strict_types=1);

use Lou\Admin\AdminApp;
use Lou\Content\ChangeGroups;
use Lou\Support\Fs;

// The Dashboard: what is not live yet, counted the way people see it.

test('changes: a page or an entry is one change, whatever files it is in, and pictures come with it', function () {
    $files = ['content/pages/about/hu.json', 'content/pages/about/en.json', 'content/entries/news/open-day/en.json',
        'content/entries/news/open-day/shared.json', 'assets/uploads/open-day.jpg', 'media.json', 'menu.json'];
    check(array_map('strval', array_keys(ChangeGroups::of($files))) === ['pages/about', 'entries/news/open-day', 'uploads', 'menu.json'], json_encode(ChangeGroups::of($files)));
    check(ChangeGroups::count($files) === 3, 'page, entry, menu');
    check(ChangeGroups::count(['assets/uploads/a.jpg', 'assets/uploads/b.jpg']) === 1, 'pictures alone are one change');
    check(ChangeGroups::count([]) === 0, 'nothing');
});

test('dashboard: says what visitors don\'t see yet by title, and that everything is published otherwise', function () {
    [$admin] = admin_setup();
    $get = fn (): string => $admin->handle(admin_req('GET', 'dashboard', [], ['headers' => ['accept' => 'text/html']]))->body;
    contains($get(), 'No changes');
    foreach (['hu' => 'Cégünkről', 'en' => 'Who we are'] as $lang => $title) {
        $r = $admin->handle(admin_req('POST', 'meta', ['page' => 'about', 'lang' => $lang, 'title' => $title]));
        check($r->status === 200, $r->body);
    }
    $body = $get();
    contains($body, 'You have 1 change that visitors don’t see yet');
    contains($body, 'Cégünkről');
    contains($body, '1 change</a>', 'the top bar counts the same');
    contains($body, 'Needs a look');
    contains($body, '?r=security#admin-address');
});

test('dashboard: a plugin\'s "attention" lines are shown; form messages that were not sent on are one', function () {
    [$admin, , $app] = admin_setup();
    $db = new Lou\Db\Database($app->databaseFile());
    $get = fn (): string => $admin->handle(admin_req('GET', 'dashboard', [], ['headers' => ['accept' => 'text/html']]))->body;
    check(!str_contains($get(), 'not sent on'), 'nothing failed yet');
    $db->run('INSERT INTO submissions (form, lang, data, status, results, created_at) VALUES (?, ?, ?, ?, ?, ?)',
        ['contact', 'en', json_encode(['name' => 'Julia <b>Example</b>', 'message' => "Hello,\n  a quote please"]), 'failed',
            json_encode([['action' => 'email', 'ok' => false]]), gmdate('Y-m-d H:i:s')]);
    $body = $get();
    contains($body, '1 form message was not sent on');
    contains($body, 'Hello, a quote please', 'the first line of the message');
    contains($body, 'Julia &lt;b&gt;Example');
});
