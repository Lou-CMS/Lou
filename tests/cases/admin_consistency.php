<?php

declare(strict_types=1);

use Lou\Admin\FileDrop;

// One look for the same thing across the admin (UI audit, part B).

test('file pickers: one drop box that takes a dropped file and still works as a plain file input', function () {
    $html = FileDrop::html('Backup <b>file</b>', 'Drop it', 'Choose file', ['name' => 'backup', 'accept' => '.zip"x', 'required' => true, 'multiple' => false]);
    contains($html, '<label class="media-drop file-drop" data-file-drop>', 'the whole box is the label, so a click opens the file dialog');
    contains($html, '<strong>Backup <b>file</b></strong>', 'label is HTML from $t');
    contains($html, '<input class="visually-hidden" type="file" name="backup" accept=".zip&quot;x" required>', 'attributes escaped, false ones left out');
    $js = (string) file_get_contents(dirname(__DIR__, 2) . '/stubs/_lou/admin.js');
    contains($js, "document.querySelectorAll('[data-file-drop]')");

    // every file picker outside the image fields and the Media page's own upload box uses it
    $root = dirname(__DIR__, 2);
    foreach ([...glob("$root/src/Admin/views/*.php"), ...glob("$root/plugins/*/views/*.php")] as $f) {
        if (in_array(basename($f), ['_field.php', 'media.php', 'edit.php', 'site-details.php'], true)) continue;
        check(!str_contains((string) file_get_contents($f), 'type="file"'), basename($f) . ': a bare file input');
    }

    [$admin] = admin_setup();
    $page = $admin->handle(admin_req('GET', 'backup-restore', [], ['headers' => ['accept' => 'text/html']]))->body;
    contains($page, 'data-file-drop><svg class="media-drop-icon"');
    contains($page, 'type="file" name="backup" accept=".zip,.lou" required>');
});

test('empty lists show the same empty card, and a page header keeps one main action', function () {
    [$admin] = admin_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    foreach (['backups' => 'No backups yet.', 'history' => 'No history yet.', 'redirects' => 'No redirects yet.', 'share-links' => 'No shared links.'] as $route => $text) {
        $page = $admin->handle(admin_req('GET', $route, [], $html))->body;
        contains($page, '<div class="empty"><p><strong>' . $text . '</strong></p><p class="muted">', "$route: what is missing, then what the page is for");
    }
    $review = $admin->handle(admin_req('GET', 'review', [], $html))->body;
    contains($review, '<section class="empty review-empty">');
    $redirects = $admin->handle(admin_req('GET', 'redirects', [], $html))->body;
    contains($redirects, '<div class="page-actions">' . "\n" . '    <a class="btn" href="/_lou/admin.php?r=redirects-import">Import</a>', 'secondary actions sit on the right');
});

test('admin styles: one intro style, one form width, full-width cards, small folds inside cards', function () {
    $css = (string) file_get_contents(dirname(__DIR__, 2) . '/stubs/_lou/admin.css');
    contains($css, '.lead{max-width:75ch;color:var(--muted)}');
    contains($css, '.stack{display:grid;gap:.75rem;max-width:52rem}');
    check(!str_contains($css, 'max-width:44rem;box-shadow'), 'cards are not capped');
    contains($css, '.widget .fold:not(.fold-card):not(.fold-panel)>summary{display:inline-flex');
    contains($css, '.widget .table{border:0;box-shadow:none}');
    contains($css, '.widget-actions{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;margin:1em 0}', 'a form row of buttons at the end of a card keeps the same space below as a paragraph');
    check(!preg_match('/\.flow\{[^}]*max-width/', $css), 'Review steps are full width');

    [$admin] = admin_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    $profile = $admin->handle(admin_req('GET', 'profile', [], $html))->body;
    contains($profile, '<button class="btn btn-primary" type="submit">Change password</button>', 'a form\'s main button is filled');
    $code = $admin->handle(admin_req('GET', 'code', [], $html))->body;
    contains($code, '<details class="fold fold-small before-paste"><summary>Before you paste</summary>', 'one notice, the rest folded');
    foreach (['code', 'custom-css', 'site-details', 'site-menu', 'search-engines', 'redirects-import', 'theme', 'updates', 'maintenance'] as $r) {
        $page = $admin->handle(admin_req('GET', $r, [], $html))->body;
        check(substr_count($page, '<p class="lead">') === 1, "$r has one intro");
        check(preg_match('#</h1>(?:(?!<section|<form|<p|<div).)*<p class="lead">#s', $page) === 1, "$r: the intro comes right after the title");
    }
    $security = $admin->handle(admin_req('GET', 'security', [], $html))->body;
    contains($security, '<fieldset class="stack plain perm-feature">');
});

test('phones: the page editor has a short bar with a ☰ sheet; the top bar shows only the L icon', function () {
    [$admin] = admin_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    $edit = $admin->handle(admin_req('GET', 'edit', [], ['query' => ['page' => 'home', 'lang' => 'hu']] + $html))->body;
    contains($edit, 'id="panel-toggle" aria-expanded="false" aria-controls="ed-panel" aria-label="Page options"');
    $css = (string) file_get_contents(dirname(__DIR__, 2) . '/stubs/_lou/admin.css');
    contains($css, '.editor>.panel{display:none;', 'the page has the screen until ☰ is pressed');
    contains($css, '.editor>.panel.text-open:not(.sheet-open){display:block;inset:auto 0 0', 'rich text slides up from the bottom');
    contains($css, '.topbar-brand .brand-word{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}', 'the word stays for screen readers');
    $js = (string) file_get_contents(dirname(__DIR__, 2) . '/stubs/_lou/admin-editor.js');
    contains($js, "panel.classList.toggle('sheet-open', open)");
});

test('Users and AI assistants are two pages of one menu section, without a second navigation; hints sit under their fields', function () {
    [$admin] = admin_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    $users = $admin->handle(admin_req('GET', 'users', [], $html))->body;
    $assistants = $admin->handle(admin_req('GET', 'assistants', [], $html))->body;
    check(!str_contains($users . $assistants, '<nav class="tabs"'), 'no People / AI assistants pills');
    contains($assistants, '<h1>AI assistants</h1>');
    contains($users, '<h1>Users</h1>');
    $css = (string) file_get_contents(dirname(__DIR__, 2) . '/stubs/_lou/admin.css');
    contains($css, '.stack>:is(label,.cols,.field-row,.input-prefix)+p.muted{font-size:13px');
});

test('one look: forms sit in cards, back links above the title, one style for tabs and fold arrows', function () {
    $root = dirname(__DIR__, 2);
    $views = [...glob("$root/src/Admin/views/*.php"), ...glob("$root/plugins/*/views/*.php")];
    foreach ($views as $f) {
        $s = (string) file_get_contents($f);
        if (basename($f) !== 'edit.php' && preg_match('/>← /', $s) && basename($f) !== 'site-menu.php') {
            contains($s, 'class="back-link"', basename($f));
            check(!preg_match('/<h1.*class="back-link"/s', $s), basename($f) . ': the back link comes before the title');
        }
        check(!preg_match('/>\s*<\?= \$t\(\$r\[\'status\'\]\)/', $s), basename($f) . ': a bare status code');
    }
    [$admin] = admin_setup();
    $get = static fn (string $r): string => $admin->handle(admin_req('GET', $r, [], ['headers' => ['accept' => 'text/html']]))->body;
    foreach (['page-new', 'backup-new', 'backup-restore'] as $r) {
        contains($get($r), 'class="card stack"', $r);
    }
    contains($get('redirects'), 'class="widget settings-section stack">');
    $css = (string) file_get_contents("$root/stubs/_lou/admin.css");
    contains($css, '.lang-switch,.tabs,.media-types{', 'languages, filters and file types share the tab look');
    contains($css, ':is(.diff,.tech)>summary::before{', 'no browser triangles');
    check(!preg_match('/\.table[^{]*thead th\{[^}]*uppercase/', $css), 'one table header style');
});

test('top bar: the draft pill, the MCP switch even while it is off, and the account menu', function () {
    [$admin] = admin_setup();
    $get = static fn (): string => $admin->handle(admin_req('GET', 'dashboard', [], ['headers' => ['accept' => 'text/html']]))->body;
    $page = $get();
    check(!str_contains($page, 'class="topbar-status"'), 'no pill without changes');
    contains($page, 'class="topbar-mcp');
    contains($page, '<span class="avatar" aria-hidden="true">B</span><span class="topbar-name">bence</span>');
    check((bool) preg_match('#<div class="account-menu">.*r=profile.*r=logout.*</div>#s', $page), 'profile and Log out');
    $admin->handle(admin_req('POST', 'save', ['page' => 'about', 'lang' => 'hu', 'field' => 'hero.title', 'type' => 'text', 'value' => 'Shell']));
    contains($get(), '<span class="hide-sm">Draft:&nbsp;</span>1 change</a>');
});

test('Review and Forms call things by their names, not their ids', function () {
    $label = Lou\Content\ChangeList::label('content/entries/news/open-day/en.json', '{"title":"Open day"}', null, ['news' => 'News']);
    check($label === 'News: Open day (English)', $label);
    check(Lou\Support\Str::words('quote-request') === 'Quote request' && Lou\Support\Str::words('űrlap_2') === 'Űrlap 2', 'ids as words');
    $problem = static fn (array $r): string => Lou\Plugin\Forms\Names::problem((string) json_encode($r));
    check($problem([['action' => 'email', 'ok' => false], ['action' => 'webhook', 'ok' => true]]) === 'Email not sent', 'only the email');
    check($problem([['action' => 'subscribe', 'ok' => false]]) === 'Not added to the newsletter', 'only the newsletter');
    check($problem([['action' => 'email', 'ok' => false], ['action' => 'webhook', 'ok' => false]]) === 'Not everything was sent', 'several');
});

test('admin on phones: the side menu has a shade that closes it, and lies above the save bar of a form', function () {
    [$admin] = admin_setup();
    $page = $admin->handle(admin_req('GET', 'pages', [], ['headers' => ['accept' => 'text/html']]))->body;
    contains($page, '<div class="menu-shade" id="menu-shade"></div>');
    $js = (string) file_get_contents(dirname(__DIR__, 2) . '/stubs/_lou/admin.js');
    contains($js, "document.getElementById('menu-shade').addEventListener('click', closeMenu)");
    $css = (string) file_get_contents(dirname(__DIR__, 2) . '/stubs/_lou/admin.css');
    check(preg_match('/\.save-bar\{[^}]*z-index:(\d+)/', $css, $bar) === 1, 'save bar');
    check(preg_match('/body\.menu-open \.menu-shade\{[^}]*z-index:(\d+)/', $css, $shade) === 1, 'shade');
    check(preg_match_all('/\.sidebar\{[^}]*z-index:(\d+)/', $css, $menu) >= 1, 'side menu');
    check((int) $bar[1] < (int) $shade[1] && (int) $shade[1] < max(array_map('intval', $menu[1])), "save bar $bar[1] < shade $shade[1] < menu");
});

test('admin on phones: the maintenance pill is an icon that still says what it means', function () {
    [$admin, , $app] = admin_setup();
    (new Lou\Build\Maintenance($app))->turnOn('anna', null);
    $page = $admin->handle(admin_req('GET', 'pages', [], ['headers' => ['accept' => 'text/html']]))->body;
    check(preg_match('#<a class="topbar-maint is-on"[^>]* title="The site is down for visitors[^>]*>.*?<span class="label-short">Maintenance</span><svg class="ico"#', $page) === 1, 'title, short label and icon');
});

test('tables: a checkbox cell is not laid out like a checkbox label', function () {
    foreach (glob(dirname(__DIR__, 2) . '/{src/Admin,plugins/*}/views/*.php', GLOB_BRACE) as $f) {
        check(preg_match('/<t[hd] class="(?:[^"]* )?check[ "]/', (string) file_get_contents($f)) === 0, basename($f) . ': use col-check');
    }
});

test('redirects: a row shows from and to, and its menu changes or deletes it', function () {
    [$admin] = admin_setup();
    $admin->handle(admin_req('POST', 'redirect', ['from' => '/old/', 'action' => '410']));
    $page = $admin->handle(admin_req('GET', 'redirects', [], ['headers' => ['accept' => 'text/html']]))->body;
    contains($page, '<table class="table page-list redirects">');
    check(preg_match('#<td class="page-acts">\s*<details class="more" data-popup>.*?</details>#s', $page, $m) === 1, 'the row menu');
    foreach (['name="from" value="/old/"', '<select name="target">', 'name="action" value="page"', 'name="action" value="410"', 'name="action" value="delete"', 'data-confirm='] as $part) {
        contains($m[0], $part);
    }
});

test('admin on phones: fields are 16px and buttons 2.5rem on touch screens, and the page editor talks about tapping', function () {
    $css = (string) file_get_contents(dirname(__DIR__, 2) . '/stubs/_lou/admin.css');
    check(preg_match('/^@media\(pointer:coarse\)\{\n(.*?)^\}/ms', $css, $m) === 1, 'the touch rules');
    check(preg_match('/input:not\([^)]*\),textarea,select\{font-size:16px/', $m[1]) === 1, 'iPhones zoom in on smaller fields');
    check(preg_match('/\.btn,[^{]*\{min-height:2\.5rem/', $m[1]) === 1, 'buttons');
    contains($m[1], '.for-touch{display:block}.for-mouse{display:none}');
    [$admin] = admin_setup();
    $page = $admin->handle(admin_req('GET', 'edit', [], ['query' => ['page' => 'home', 'lang' => 'en'], 'headers' => ['accept' => 'text/html']]))->body;
    contains($page, '<p class="muted for-touch">Tap a text or an image on the page.');
    contains($page, '<p class="muted for-mouse">Point at a text or an image on the page');
});

test('terms on phones: every cell says what it is, and Delete has a label', function () {
    [$admin, , $app] = admin_setup();
    collections_site($app->root);
    $page = $admin->handle(admin_req('GET', 'terms', [], ['query' => ['taxonomy' => 'topic', 'collection' => 'news'], 'headers' => ['accept' => 'text/html']]))->body;
    contains($page, '<td data-label="Name (EN)">');
    contains($page, '<td data-label="Name (HU)">');
    contains($page, 'class="term-count" data-label="Entries"');
    check(preg_match('#<td class="term-delete"><label class="check"><input type="checkbox" name="delete\[[^"]+" value="1"> <span>Delete</span></label>#', $page) === 1, 'Delete');
});

test('dates typed into a field: in words, or in the picked format, and never moved by a time zone', function () {
    $en = Lou\Admin\I18n::load('en');
    $hu = Lou\Admin\I18n::load('hu');
    $now = gmmktime(23, 30, 0, 12, 20, 2026);
    $far = Lou\Admin\Prefs::fromArray(['timezone' => 'Pacific/Auckland']);
    contains($far->fieldDate('2026-12-20', $en, $now), '>20 December</time>');
    contains($far->fieldDate('2025-03-01', $en, $now), '>1 March 2025</time>');
    contains($far->fieldDate('2026-12-20T18:05', $en, $now), 'datetime="2026-12-20T18:05"');
    contains($far->fieldDate('2026-12-20', $hu, $now), '>december 20.</time>');
    contains(Lou\Admin\Prefs::fromArray(['date_format' => 'iso'])->fieldDate('2026-12-20', $en, $now), '>2026-12-20</time>');
    check($far->fieldDate('soon <b>', $en, $now) === 'soon &lt;b&gt;', 'anything else as it is, escaped');
});

test('admin: a page is called what its menu item says, and plain forms have a plain Save', function () {
    [$admin, , $app] = admin_setup();
    collections_site($app->root);
    $get = static fn (string $r, array $q = []): string => $admin->handle(admin_req('GET', $r, [], ['query' => $q, 'headers' => ['accept' => 'text/html']]))->body;
    foreach (['share-links' => 'Shared links', 'submissions' => 'Submissions', 'settings' => 'General settings'] as $r => $title) {
        $page = $get($r);
        contains($page, "<h1>$title</h1>");
        check(preg_match('#<title>' . $title . '\b#', $page) === 1, "$r: the tab's title too");
    }
    foreach (['code', 'custom-css', 'site-menu', 'email'] as $r) {
        contains($get($r), '<button class="btn btn-primary" type="submit">Save</button>', $r);
    }
    contains($get('terms', ['taxonomy' => 'topic', 'collection' => 'news']), '<button class="btn btn-primary" type="submit">Save</button>', 'terms');
    contains($get('security'), 'Save two-step login', 'a page with several forms says what each saves');
    check(preg_match('#<h1>Pages</h1>\s*<a class="btn btn-primary" href="[^"]*r=page-new">Add a page</a>#', $get('pages')) === 1, 'the main button is next to the title');
});

test('admin: one language switch, with the names of the languages', function () {
    [$admin, , $app] = admin_setup();
    collections_site($app->root);
    $get = static fn (string $r, array $q = []): string => $admin->handle(admin_req('GET', $r, [], ['query' => $q, 'headers' => ['accept' => 'text/html']]))->body;
    foreach ([$get('site-menu'), $get('site-details'), $get('entry', ['collection' => 'news', 'id' => 'new-office', 'lang' => 'en'])] as $page) {
        $from = (int) strpos($page, '<nav class="lang-switch"');
        $nav = substr($page, $from, (int) strpos($page, '</nav>', $from) - $from);
        contains($nav, '<span lang="en">English</span>');
        contains($nav, '<span lang="hu">Magyar</span>');
    }
});

test('admin: deleting is an outlined red button on a page, and pictures are chosen in the drop box', function () {
    [$admin, , $app] = admin_setup();
    foreach (glob(dirname(__DIR__, 2) . '/{src/Admin,plugins/*}/views/*.php', GLOB_BRACE) as $f) {
        check(!preg_match('/class="btn btn-link link-danger"/', (string) file_get_contents($f)), basename($f) . ': btn-danger instead');
    }
    $get = static fn (string $r, array $q = []): string => $admin->handle(admin_req('GET', $r, [], ['query' => $q, 'headers' => ['accept' => 'text/html']]))->body;
    $edit = $get('edit', ['page' => 'home', 'lang' => 'en']);
    $dialog = substr($edit, (int) strpos($edit, '<dialog id="image-dialog">'));
    check(preg_match('#data-file-drop>.*?name="file"#s', $dialog) === 1, 'the page editor');
    contains($dialog, '<button class="btn" type="button" id="image-cancel">Cancel</button>');
    foreach (['site-details', 'edit'] as $r) {
        check(!preg_match('#<label>[^<]*<input type="file"#', $r === 'edit' ? $edit : $get($r)), "$r has no bare file field");
    }
});

test('keyboard: a row menu closes when Tab leaves it, and the page editor gives the focus back to the list', function () {
    $dir = dirname(__DIR__, 2) . '/stubs/_lou';
    $admin = (string) file_get_contents("$dir/admin.js");
    check(preg_match("#querySelectorAll\('details\[data-popup\]'\)\.forEach\(function \(box\) \{.*?addEventListener\('focusout', function \(e\) \{\s*"
        . "if \(box\.open && e\.relatedTarget && !box\.contains\(e\.relatedTarget\)\) box\.open = false;#s", $admin) === 1,
        'an open menu does not stay over the rows below; a click inside (no new focus yet) leaves it open');
    contains($admin, "if (e.key === 'Escape' && box.open) { box.open = false; box.querySelector('summary').focus(); }", 'Escape closes it and goes back to its button');
    $editor = (string) file_get_contents("$dir/admin-editor.js");
    contains($editor, "var back = !another && textBox.contains(document.activeElement) ? text.field : null;", 'the text box remembers where the keyboard came from');
    contains($editor, "fieldBox.querySelectorAll('button').forEach(function (b) { if (b.dataset.field === back) b.focus(); });", 'and a closed box hands the focus to that line');
    contains($editor, "closeText(true);", 'picking another text moves on to its box instead');
    contains($editor, "var held = fieldBox.contains(document.activeElement) ? document.activeElement.dataset.field : null;", 'a save draws the list again');
    contains($editor, "if (b.dataset.field === held) b.focus();", 'and the line keeps the focus');
});
