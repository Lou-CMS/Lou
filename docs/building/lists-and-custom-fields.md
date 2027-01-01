# Lists and custom fields

News, jobs, team members, recipes: things that come in lists. In Lou, such a list is a **collection**, and one item in it is an **entry**. You describe a collection once, and editors get a form to fill in, a list to manage, and a page for every entry.

This page adds news to the bakery from [Your first template](first-template.md).

## 1. Describe the collection

`site/collections/news.json`:

```json
{
  "label": "News",
  "singular": "News item",
  "base": "news",
  "template": "news-item",
  "sort": "-date",
  "summary": "lead",
  "fields": {
    "date": { "type": "date", "required": true, "translate": false },
    "lead": { "type": "textarea", "max": 200, "label": "Summary" },
    "photo": { "type": "image", "ratio": "3:2" },
    "body": { "type": "rich", "label": "Text" }
  }
}
```

| Key | What it does |
| --- | --- |
| `base` | The page the entries belong to. An entry’s address is that page’s address plus its own |
| `template` | The template for one entry |
| `sort` | The order. `-date` is newest first |
| `summary` | The field search engines and lists use as the description |
| `fields` | The form editors fill in. See [Field types](../reference/field-types.md) |

`"translate": false` keeps one value for every language, which is right for a date or a price.

Leave `base` out for things without a page of their own, such as opinions of customers. Templates can still list them.

## 2. Add the page that lists them

`site/content/pages/news/en.json`:

```json
{
  "slug": "news",
  "title": "News",
  "description": "New breads, holiday opening hours and everything else that happens at Example Bakery.",
  "template": "news",
  "list": { "collection": "news", "per_page": 10 }
}
```

With `per_page`, Lou makes a second page when there are more than ten entries, and a third after twenty.

`site/menu.json`:

```json
["home", "news", "visit"]
```

## 3. Write the two templates

The list, `site/templates/news.php`:

```php
<?php $v->layout('layout') ?>
<h1<?= $v->editable('title') ?>><?= $v->title() ?></h1>
<?php foreach ($v->entries() as $item): ?>
  <article>
    <h2><a href="<?= $item->url() ?>"><?= $item->title() ?></a></h2>
    <p><time datetime="<?= $item->date('date', 'iso') ?>"><?= $item->date('date') ?></time></p>
    <p><?= $item->text('lead') ?></p>
  </article>
<?php endforeach ?>
<?php $pages = $v->pagination() ?>
<?php if ($pages['total'] > 1): ?>
  <nav aria-label="Pages">
    <?php if ($pages['prev'] !== ''): ?><a href="<?= $pages['prev'] ?>">Newer</a><?php endif ?>
    <?php if ($pages['next'] !== ''): ?><a href="<?= $pages['next'] ?>">Older</a><?php endif ?>
  </nav>
<?php endif ?>
```

One entry, `site/templates/news-item.php`:

```php
<?php $v->layout('layout') ?>
<article>
  <h1<?= $v->editable('title') ?>><?= $v->title() ?></h1>
  <p><time datetime="<?= $v->date('date', 'iso') ?>"><?= $v->date('date') ?></time></p>
  <?php if ($v->has('photo')): ?><?= $v->image('photo', ratio: '3:2') ?><?php endif ?>
  <div<?= $v->editable('body', 'html') ?>><?= $v->html('body') ?></div>
</article>
```

An entry in a list has the same helpers as the page: `text()`, `html()`, `image()`, `date()` and so on. You write `$item->text('lead')` instead of `$v->text('lead')`.

## 4. Add an entry

People do this in the admin, where **News** now has its own place in the menu. As files, an entry is a folder with one file per language, plus `shared.json` for what is the same in all of them.

`site/content/entries/news/rye-week/en.json`:

```json
{
  "slug": "rye-week",
  "title": "A week of rye",
  "fields": {
    "lead": "Five rye breads in five days, from a light one to one that is nearly black.",
    "body": "<p>From Monday we bake a different rye bread every day.</p>"
  }
}
```

`site/content/entries/news/rye-week/shared.json`:

```json
{
  "fields": { "date": "2026-10-05" }
}
```

## The latest news on another page

`$v->entries()` works in any template when you name the collection. This shows the newest three:

```php
<?php foreach ($v->entries('news', limit: 3) as $item): ?>
  <a href="<?= $item->url() ?>"><?= $item->title() ?></a>
<?php endforeach ?>
```

You can also filter: `where: ['featured' => true]` takes only entries where the field `featured` is ticked.

<details><summary>Categories and tags</summary>

They are called terms, and a set of them is a taxonomy. Describe it in `site/taxonomies/topic.json`:

```json
{
  "label": "Topics",
  "singular": "Topic",
  "base": "news",
  "path": "topic"
}
```

Then add `"taxonomies": ["topic"]` to the collection. The terms are in `site/content/terms/topic/en.json`:

```json
{
  "bread": { "name": "Bread" },
  "opening-hours": { "name": "Opening hours" }
}
```

Each term that has entries gets a page, here `/news/topic/bread/`. It uses `templates/term.php`, which looks like the list above: `$v->entries()` gives the entries of the term, and `$v->term()->title()` its name.

In the template of an entry, `$v->terms('topic')` lists its terms.

</details>

<details><summary>Entries that point to each other</summary>

A field of the type `entry` links to an entry of another collection, such as the author of a news item:

```json
"author": { "type": "entry", "collection": "people" }
```

In the template, `$v->entry('author')?->title()` prints the name. The `?` is for entries where nobody chose an author. With `"multiple": true`, use `$v->related('authors')`, which gives a list.

</details>

<details><summary>Feed and search engine data</summary>

Two more keys in the collection’s file:

- `"feed": true` makes an Atom feed of the newest entries. `$v->feed('news')` gives its address for a link.
- `"schema": "NewsArticle"` tells search engines that these are news articles, with their date, author and picture. `Article` and `BlogPosting` work too.

</details>

## Next

[Forms](forms.md) lets visitors write back.
