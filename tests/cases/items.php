<?php

declare(strict_types=1);

use Lou\App;
use Lou\Bridge\TemplateGuard;
use Lou\Build\Builder;
use Lou\Content\Site;
use Lou\LouException;
use Lou\Support\Fs;
use Lou\Template\Item;
use Lou\View;

/** collections_site() with texts that need escaping, a picture, a page link in rich text and a child page. */
function items_site(): string
{
    $root = install();
    collections_site($root);
    $s = "$root/site";
    editJson("$s/collections/news.json", function (array $d): array {
        $d['fields']['cover'] = 'image';
        return $d;
    });
    editJson("$s/content/entries/news/new-line/en.json", function (array $d): array {
        $d['title'] = 'Fish & <chips>';
        $d['description'] = 'Tom & "Jerry"';
        $d['fields']['lead'] = 'A "new" <line>';
        $d['fields']['body'] = '<p>Body <script>x()</script><a href="page:contact">write to us</a></p>';
        $d['fields']['cover'] = ['src' => '/assets/img/hero.svg', 'alt' => 'A & B', 'width' => 800, 'height' => 400];
        return $d;
    });
    foreach (['en' => 'Our team', 'hu' => 'Csapatunk'] as $lang => $title) {
        Fs::writeJson("$s/content/pages/team/$lang.json", ['slug' => "team-$lang", 'title' => "$title & co", 'menu_label' => 'Team', 'template' => 'page',
            'parent' => 'about', 'description' => 'Who <we> are', 'fields' => ['summary' => 'Five <people>', 'hero' => ['title' => 'x']]]);
    }
    return $root;
}

/** @param list<Item> $items */
function item_by_id(array $items, string $id): Item
{
    foreach ($items as $item) {
        if ($item['id'] === $id) {
            return $item;
        }
    }
    throw new RuntimeException("no item '$id'");
}

test('list items: an entry has the helpers $v has, print-ready, and the array form reads the same values', function () {
    $site = Site::load(new App(items_site()));
    $v = new View($site, $site->page('news', 'en'));
    $e = item_by_id($v->entries('news'), 'new-line');
    check($e instanceof Item, 'entries() hands out items');

    // what a helper returns is ready to print: escaped once
    check($e->title() === 'Fish &amp; &lt;chips&gt;' && $e->title() === $e['title'], $e->title());
    check($e->description() === 'Tom &amp; &quot;Jerry&quot;' && $e->description() === $e['description'], $e->description());
    check($e->url() === '/en/news/new-line/' && $e->url() === $e['url'], $e->url());
    check($e->id() === 'new-line' && $e->collection() === 'news' && $e->label() === $e->title(), 'id, collection, label');
    check($e->text('lead') === 'A &quot;new&quot; &lt;line&gt;', $e->text('lead'));
    check($e->text('nope', 'a < b') === 'a &lt; b' && $e->has('lead') && !$e->has('nope'), 'defaults and has()');
    $body = $e->html('body');
    check(!str_contains($body, 'script') && str_contains($body, 'href="' . $site->url('contact', 'en') . '"'), "rich text is sanitised, its page links resolved: $body");
    check($e->date('date', 'day') === 'May 10' && $e->date('date', 'iso') === '2026-05-10' && $e->date('date') === $v->dateOf($e['fields']['date']), $e->date('date', 'day'));
    $img = $e->image('cover', 'card', sizes: '33vw');
    check($img !== '' && $img === $v->img($e['fields']['cover'], 'card', sizes: '33vw') && str_contains($img, 'alt="A &amp; B"'), $img);
    check($e->image('nope') === '' && $e->file('nope') === '' && $e->video('nope') === '' && $e->embed('nope') === '' && $e->markup('nope') === ''
        && $e->fileSize('nope') === '' && $e->fileType('nope') === '', 'empty fields print nothing');

    // field() alone is the stored value, as $v->field() is
    check($e->field('lead') === 'A "new" <line>' && $e->field('lead') === $e['fields']['lead'] && $e->field('nope', 7) === 7, 'field() is as stored');
    check(isset($e['fields']['lead']) && empty($e['fields']['nope']) && !isset($e['nope']) && $e['nope'] === null, 'the array form answers isset and empty');

    // terms of an entry, and the terms of a taxonomy
    $topic = $e->terms('topic')[0];
    check($topic instanceof Item && $topic->title() === 'Products' && $topic->title() === $e['terms']['topic'][0]['name']
        && $topic->url() === '/en/news/topic/products/' && $e->terms('nope') === [], 'terms of an entry');
    $all = item_by_id($v->terms('topic', true), 'company');
    check($all->title() === 'Company' && $all->count() === 2 && $all->count() === $all['count'] && $all->parent() === '', 'all terms, with how many entries have each');

    // an item is read-only
    foreach ([fn () => $e['title'] = 'x', function () use ($e) { unset($e['title']); }] as $write) {
        try {
            $write();
            check(false, 'an item can be changed');
        } catch (LouException $ex) {
            contains($ex->getMessage(), 'read-only');
        }
    }
    try {
        $e->image('cover', ratio: 'wide');
        check(false, 'a wrong ratio passes');
    } catch (LouException $ex) {
        contains($ex->getMessage(), 'ratio');
    }
});

test('list items: one item from entry(), next(), prev() and term(); child pages and menu items', function () {
    $site = Site::load(new App(items_site()));
    $v = new View($site, $site->page('news/new-line', 'en'));
    $author = $v->entry('author');
    check($author?->title() === 'Ann Example' && $author->text('role') === 'Editor' && $author->url() === '', 'a linked entry of a collection without pages');
    check($v->related('author')[0]->title() === 'Ann Example', 'related()');
    check($v->next()?->title() === 'Our new office' && $v->prev()?->title() === 'Ten years' && $v->next()['url'] === $v->next()->url(), 'neighbours');
    check($v->terms('topic')[0]->title() === 'Products', "the entry's own terms");

    $t = (new View($site, $site->page('topic:company', 'en')))->term();
    check($t?->title() === 'Company' && $t->taxonomy() === 'topic' && $t['taxonomy'] === 'topic' && $t->id() === 'company', 'the term of a term page');
    check((new View($site, $site->page('news', 'en')))->term() === null, 'none elsewhere');

    $about = new View($site, $site->page('about', 'en'));
    $kids = $about->children();
    check(count($kids) === 1 && $kids[0]->title() === 'Our team &amp; co' && $kids[0]->label() === 'Team' && $kids[0]->description() === 'Who &lt;we&gt; are'
        && $kids[0]->url() === '/en/about-us/team-en/' && $kids[0]->text('summary') === 'Five &lt;people&gt;' && $kids[0]->text('hero.title') === 'x'
        && $kids[0]['title'] === $kids[0]->title() && $kids[0]['fields']['summary'] === 'Five <people>', 'child pages: ' . $kids[0]->url());

    $menu = $about->menu();
    $active = array_values(array_filter($menu, fn (Item $m) => $m->active()));
    check(count($menu) > 1 && count($active) === 1 && $active[0]->id() === 'about' && $active[0]['active'] === true, 'the menu marks the page being rendered');
    check($menu[0]->title() === $menu[0]['label'] && $menu[0]->label() === $menu[0]['label'] && $menu[0]->url() === $menu[0]['url'] && $menu[0]->children() === $menu[0]['children'], 'a menu item');
    check($menu[0]->text('hero.title') === '' && !$menu[0]->has('hero.title'), 'a menu item has no fields (menus read only what pages are called)');
});

test('list items: nothing of a list item is marked as editable, and the page keeps its own marks', function () {
    $site = Site::load(new App(items_site()));
    $v = new View($site, $site->page('about', 'en'), View::MODE_EDIT);
    $e = item_by_id($v->entries('news'), 'new-line');
    $out = $e->image('cover', ratio: '16:9') . $e->html('body') . $e->text('lead');
    check($out !== '' && !str_contains($out, 'data-lou'), "an item's helpers add no editor marks: $out");
    check(str_contains($v->editable('hero.title'), 'data-lou-field="hero.title"') && $v->text('hero.title') !== '' && $v->field('lead') === null,
        'after an item helper, $v reads and marks its own page again');
    // also when the item's helper fails
    try {
        $e->image('cover', ratio: 'wide');
    } catch (LouException) {
    }
    check($v->has('hero.title') && str_contains($v->editable('hero.title'), 'data-lou-field'), 'and after one that failed');
});

test('list items: a template in the item form passes the check and builds the same page as the array form', function () {
    $root = items_site();
    $forms = [
        'array' => '<ul><?php foreach ($v->entries("news") as $e): ?><li><a href="<?= $e["url"] ?>"><?= $e["title"] ?></a> <?= $v->dateOf($e["fields"]["date"], "day") ?> <?= $v->e($e["fields"]["lead"] ?? "") ?>'
            . '<?= $v->img($e["fields"]["cover"] ?? null, sizes: "33vw") ?><?php foreach ($e["terms"]["topic"] ?? [] as $t): ?> [<a href="<?= $t["url"] ?>"><?= $t["name"] ?></a>]<?php endforeach ?></li><?php endforeach ?></ul>'
            . '<nav><?php foreach ($v->menu() as $m): ?><a href="<?= $m["url"] ?>"<?= $m["active"] ? " aria-current" : "" ?>><?= $m["label"] ?></a><?php endforeach ?></nav>'
            . '<?php foreach ($v->children() as $c): ?><p><a href="<?= $c["url"] ?>"><?= $c["label"] ?></a> <?= $c["description"] ?> <?= $v->e($c["fields"]["summary"]) ?></p><?php endforeach ?>',
        'item' => '<ul><?php foreach ($v->entries("news") as $e): ?><li><a href="<?= $e->url() ?>"><?= $e->title() ?></a> <?= $e->date("date", "day") ?> <?= $e->text("lead") ?>'
            . '<?= $e->image("cover", sizes: "33vw") ?><?php foreach ($e->terms("topic") as $t): ?> [<a href="<?= $t->url() ?>"><?= $t->title() ?></a>]<?php endforeach ?></li><?php endforeach ?></ul>'
            . '<nav><?php foreach ($v->menu() as $m): ?><a href="<?= $m->url() ?>"<?= $m->active() ? " aria-current" : "" ?>><?= $m->title() ?></a><?php endforeach ?></nav>'
            . '<?php foreach ($v->children() as $c): ?><p><a href="<?= $c->url() ?>"><?= $c->label() ?></a> <?= $c->description() ?> <?= $c->text("summary") ?></p><?php endforeach ?>',
    ];
    $built = [];
    foreach ($forms as $name => $code) {
        check(TemplateGuard::check($code) === [], "the $name form passes the check: " . implode('; ', TemplateGuard::check($code)));
        file_put_contents("$root/site/templates/page.php", '<?php $v->layout("layout") ?><div id="lists">' . $code . '</div><!--end-->');
        $r = (new Builder(new App($root)))->build();
        check(!array_filter($r['warnings'], fn ($w) => !str_contains($w, 'base_url')), "no warnings ($name): " . implode(' | ', $r['warnings']));
        $html = (string) file_get_contents("$root/public/en/about-us/index.html");
        $built[$name] = substr($html, (int) strpos($html, '<div id="lists">'), (int) strpos($html, '<!--end-->') - (int) strpos($html, '<div id="lists">'));
    }
    check($built['item'] === $built['array'], "both forms print the same:\n{$built['array']}\n{$built['item']}");
    contains($built['item'], 'Fish &amp; &lt;chips&gt;</a> May 10 A &quot;new&quot; &lt;line&gt;<img');
    contains($built['item'], 'team-en/">Team</a> Who &lt;we&gt; are Five &lt;people&gt;</p>');
    check(!str_contains($built['item'], '&amp;amp;') && !str_contains($built['item'], '&amp;lt;'), 'nothing is escaped twice');
});

test('list items: the check allows an item\'s helpers on a variable as calls, and nothing else', function () {
    $fine = [
        '<?php foreach ($v->entries("news") as $post): ?><?= $post->title() ?><?= $post->image("cover", sizes: "33vw") ?><?= $v->e($post->field("lead")) ?><?php endforeach ?>',
        '<?= $v->next()?->title() ?><?= $v->prev()?->url() ?><?= $v->entry("author")?->text("role") ?><?= $v->term()?->description() ?>',
        '<?php $older = $v->next(); if ($older !== null): ?><a href="<?= $older["url"] ?>"><?= $older->title() ?></a><?php endif ?>',
        '<?php foreach ($v->menu() as $item): ?><?php foreach ($item->children() as $sub): ?><?= "{$sub->title()}" ?><?php endforeach ?><?php endforeach ?>',
        '<?= $v->partial("card", ["post" => $v->next()]) ?>',
    ];
    foreach ($fine as $code) {
        check(TemplateGuard::check($code) === [], "should pass: $code (" . implode('; ', TemplateGuard::check($code)) . ')');
    }
    $bad = [
        // an item's helpers are calls, and only its own
        '<?= $post->title ?>', '<?= "$post->title" ?>', '<?php $post->offsetGet("title") ?>', '<?php $post->offsetSet("title", 1) ?>', '<?php $post->helper("text", []) ?>',
        '<?php $post->str("id") ?>', '<?php $post->__construct() ?>', '<?php $post->data ?>',
        // nothing else has ->: whatever a variable holds, only those names can be called on it
        '<?php $x->app ?>', '<?php $x->getMessage() ?>', '<?php $x->getTrace() ?>', '<?php $x?->render() ?>', '<?php $this->title() ?>', '<?php $x->title()->y() ?>',
        '<?php $x::title() ?>', '<?php $x->{"title"}() ?>', '<?php $x->$y() ?>', '<?= $v->entries("a")->title() ?>', '<?= $v->next()?->nope() ?>', '<?= $v->next()?->title ?>',
        '<?= $v->title()->title() ?>', '<?= $v->children()[0]->title() ?>',
    ];
    foreach ($bad as $code) {
        check(TemplateGuard::check($code) !== [], "should be rejected: $code");
    }
    $names = TemplateGuard::itemHelpers();
    check(in_array('title', $names, true) && in_array('filesize', $names, true) && !array_filter($names, fn ($n) => str_starts_with($n, 'offset') || str_starts_with($n, '_')), implode(', ', $names));
});
