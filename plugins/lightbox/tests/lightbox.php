<?php

declare(strict_types=1);

use Lou\App;
use Lou\Build\Builder;
use Lou\Content\Site;
use Lou\LouException;
use Lou\Plugin\Lightbox\Options;
use Lou\Plugin\Manager;
use Lou\Plugin\Plugins;
use Lou\Settings;
use Lou\View;

/**
 * Puts $body in the services page's template and turns Lightbox on. The page (English) gets three pictures:
 * photos.0 with a description, photos.1 without, photos.2 from an address that must not become a link.
 */
function lightbox_site(string $root, string $body): App
{
    $img = imagecreatetruecolor(60, 40);
    imagepng($img, "$root/site/assets/img/photo.png");
    foreach (['en', 'hu'] as $lang) {
        editJson("$root/site/content/pages/services/$lang.json", static function (array $d): array {
            $d['fields']['photos'] = [
                ['src' => '/assets/img/photo.png', 'alt' => 'A "red" box'],
                ['src' => '/assets/img/photo.png', 'alt' => ''],
                ['src' => 'javascript:alert(1)', 'alt' => 'x'],
            ];
            $d['template'] = 'photos';
            return $d;
        });
    }
    file_put_contents("$root/site/templates/photos.php", '<?php $v->layout(\'layout\') ?>' . $body);
    $app = new App($root);
    Plugins::of($app);   // the first run turns Forms on (the example site has forms)
    Plugins::installSeed($app, 'lightbox');
    Settings::update($app, static function (array $s): array {
        $s['plugins']['lightbox']['enabled'] = true;
        return $s;
    });
    Plugins::forget($app);
    return new App($root);
}

/** The options the page carries. @return array<string, mixed> */
function lightbox_options(string $html): array
{
    check(preg_match_all('/ data-lightbox-options="([^"]*)"/', $html, $m) === 1, 'the options are on the page exactly once');
    return json_decode(html_entity_decode($m[1][0], ENT_QUOTES | ENT_HTML5), true, 8, JSON_THROW_ON_ERROR);
}

test('lightbox: pictures link to the full file, with the script and settings once, only on pages that use it', function () {
    $root = install();
    $app = lightbox_site($root, '<?= $v->lightbox->image("photos.0") ?><?= $v->lightbox->img($v->field("photos.1"), group: "b\"") ?><?= $v->lightbox->image("photos.2") ?><?= $v->lightbox->image("nothing") ?>');
    (new Builder($app))->build();
    $html = (string) file_get_contents("$root/public/en/services/index.html");
    check(preg_match_all('#<a class="lightbox-link" href="(/assets/img/photo\.png\?v=[0-9a-f]{8})" data-lightbox="([^"]*)"#', $html, $m) === 2, 'two links to the file');
    check($m[2] === ['', 'b&quot;'], 'groups, escaped');
    check(!str_contains($html, 'href="javascript:'), 'an address from the content never becomes a script link');
    check(substr_count($html, 'aria-label="Open the picture full screen"') === 1, 'a picture without a description still has a name');
    check(preg_match_all('#<script src="/_lou/lightbox\.js\?v=\d+\.\d+\.\d+" defer></script>#', $html) === 1, 'one script tag');
    $o = lightbox_options($html);
    check($o['background'] === 'dark' && $o['counter'] === true && $o['captions'] === false && $o['loop'] === true && $o['slide'] === true, 'defaults');
    check($o['text']['close'] === 'Close', 'English words');
    check(lightbox_options((string) file_get_contents("$root/public/szolgaltatasok/index.html"))['text']['close'] === 'Bezárás', 'Hungarian words');
    check(!str_contains((string) file_get_contents("$root/public/en/index.html"), 'lightbox'), 'nothing on other pages');
    check(is_file("$root/public/_lou/lightbox.js") && is_file("$root/public/_lou/lightbox.css"), 'public files');
});

test('lightbox: gallery() marks an element, the site can change the words, and the editor gets plain pictures', function () {
    $root = install();
    $app = lightbox_site($root, '<div<?= $v->lightbox->gallery("x") ?>><?= $v->lightbox->image("photos.0") ?></div>');
    editJson("$root/site/content/strings/en.json", static fn (array $s): array => ['lightbox.close' => 'Shut "it"'] + $s);
    $site = Site::load($app);
    $live = (new View($site, $site->page('services', 'en')))->render();
    contains($live, '<div data-lightbox-gallery="x" data-lightbox-options="');
    check(lightbox_options($live)['text']['close'] === 'Shut "it"', 'the site\'s own word');
    $edit = (new View($site, $site->page('services', 'en'), View::MODE_EDIT))->render();
    check(!str_contains($edit, 'lightbox'), 'no links or script in the editor');
    contains($edit, 'data-lou-field="photos.0"');
});

test('lightbox: the settings page saves to the draft, Review names the change, and is for admins only', function () {
    [$admin, , $app, $db] = admin_setup();
    lightbox_site($app->root, '<?= $v->lightbox->image("photos.0") ?>');
    Settings::update($app, static function (array $s): array {   // saved with an older Lou
        $s['plugins']['lightbox']['settings'] = ['background' => 'light', 'counter' => true, 'captions' => false, 'loop' => true, 'slide' => true];
        return $s;
    });
    Plugins::forget($app);
    (new Builder($app))->build();
    $live = static fn (): array => lightbox_options((string) file_get_contents("$app->root/public/en/services/index.html"));
    check($live()['background'] === 'light', 'a value saved before still counts');
    $html = ['headers' => ['accept' => 'text/html']];
    $page = $admin->handle(admin_req('GET', 'lightbox', [], $html));
    check($page->status === 200, "status $page->status");
    contains($page->body, 'photos.php');
    contains($page->body, 'value="light" checked');
    check(!str_contains($page->body, 'No page uses the lightbox yet'), 'it is used');

    $file = draft_site($app) . '/plugin-options.json';
    $r = $admin->handle(admin_req('POST', 'lightbox', ['background' => 'light', 'counter' => '1', 'loop' => '1'], $html));
    check($r->status === 303 || $r->status === 302, "status $r->status");
    check(json_decode((string) file_get_contents($file), true) === ['lightbox' => ['slide' => false]], 'only what changed, in the draft');
    check($live()['slide'] === true && !is_file("$app->siteDir/plugin-options.json"), 'not live yet');
    $draft = \Lou\Content\Workspace::draft($app, 'user:bence')->app();
    $site = Site::load($draft);
    check(lightbox_options((new View($site, $site->page('services', 'en'), View::MODE_PREVIEW))->render())['slide'] === false, 'the preview shows it');
    contains($admin->handle(admin_req('GET', 'lightbox', [], $html))->body, 'Your draft changes the plugin settings.');
    $review = $admin->handle(admin_req('GET', 'review', [], $html))->body;
    contains($review, 'Lightbox: Slide to the next picture with the arrows too');

    check(submit_and_publish($admin, $app)->status < 400, 'published');
    check($live()['slide'] === false && $live()['background'] === 'light', 'live');
    $admin->handle(admin_req('POST', 'lightbox', ['background' => 'light', 'counter' => '1', 'loop' => '1', 'slide' => '1'], $html));
    check(!is_file($file), 'back to what it was: no file');
    check(Options::from(['background' => '"><script>'])->background === 'dark', 'an unknown background is the default');

    [$editor, , $app2] = admin_setup('editor');
    lightbox_site($app2->root, '');
    Plugins::forget($app2);
    check($editor->handle(admin_req('GET', 'lightbox', [], $html))->status === 403, 'editors can\'t open it');
});

test('lightbox: disabling is refused while a template uses it', function () {
    $root = install();
    $app = lightbox_site($root, '<div<?= $v->lightbox->gallery() ?>></div>');
    try {
        (new Manager($app))->disable('lightbox');
        check(false, 'disable must be refused');
    } catch (LouException $e) {
        contains($e->getMessage(), 'photos.php');
    }
});

test('lightbox: assistants change its options in their draft, and nothing else', function () {
    [, , $app, $db] = admin_setup();
    lightbox_site($app->root, '<?= $v->lightbox->image("photos.0") ?>');
    Plugins::forget($app);
    $tools = new \Lou\Bridge\Tools($app, $db, 'Acme bot');
    $write = static fn (array $d): string => (string) $tools->call('write_site_file', ['path' => 'plugin-options.json', 'content' => (string) json_encode($d)]);
    $o = json_decode((string) json_encode($tools->call('describe_site', [])), true);
    $o = is_string($o) ? json_decode($o, true) : $o;
    check($o['plugin_options']['lightbox']['background'] === ['label' => 'Background', 'value' => 'dark', 'allowed' => ['dark', 'light', 'auto']], json_encode($o['plugin_options']));
    check(array_keys($o['plugin_options']) === ['lightbox'], 'no other plugin has open settings');
    foreach ([['lightbox' => ['background' => 'pink']], ['lightbox' => ['slide' => 'no']], ['lightbox' => ['enabled' => false]],
        ['forms' => ['destinations' => 'x']], ['lightbox' => ['background' => 'https://example.com']], ['lightbox' => 'dark'], ['x']] as $bad) {
        try {
            $write($bad);
        } catch (LouException) {
            continue;
        }
        check(false, 'refused: ' . json_encode($bad));
    }
    contains($write(['lightbox' => ['slide' => false]]), 'Saved plugin-options.json');
    $o = json_decode((string) json_encode($tools->call('describe_site', [])), true);
    $o = is_string($o) ? json_decode($o, true) : $o;
    check($o['plugin_options']['lightbox']['slide']['value'] === false, 'the draft\'s value');
    check(!is_file("$app->siteDir/plugin-options.json"), 'the live site is untouched');
    check(\Lou\Backup\Backup::partOf('plugin-options.json') === 'design', 'design in backups');

    // the options of a plugin that is off stay, are ignored, and don't stop a build
    file_put_contents("$app->siteDir/plugin-options.json", '{"gone": {"x": true}, "lightbox": {"loop": false, "old": "y"}}');
    $other = new \Lou\Bridge\Tools($app, $db, 'Other bot');
    contains((string) $other->call('write_site_file', ['path' => 'plugin-options.json', 'content' => '{"gone": {"x": true}, "lightbox": {"loop": true, "old": "y"}}']), 'Saved');
    (new Builder($app))->build();
    check(lightbox_options((string) file_get_contents("$app->root/public/en/services/index.html"))['loop'] === false, 'the site\'s value');
});

test('plugins: site options need a label and a default that fits', function () {
    foreach ([['a' => []], ['a' => ['label' => 'A']], ['a' => ['label' => 'A', 'default' => 'x']], ['a' => ['label' => 'A', 'default' => true, 'choices' => ['x' => 'X']]],
        ['A b' => ['label' => 'A', 'default' => true]]] as $bad) {
        try {
            \Lou\Plugin\SiteOptions::declare($bad);
        } catch (LouException) {
            continue;
        }
        check(false, 'refused: ' . json_encode($bad));
    }
    check(\Lou\Plugin\SiteOptions::declare(Options::DEFINITIONS) !== [], 'Lightbox\'s are fine');
    check((new Options())->toArray() === array_map(static fn (array $d) => $d['default'], Options::DEFINITIONS), 'the same defaults in both places');
});
