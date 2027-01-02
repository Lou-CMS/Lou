# Make things editable

A text becomes editable when its template marks it. What you don’t mark, editors can’t change. This page goes on with the bakery from [Your first template](first-template.md).

## Texts

Put `$v->editable()` into the tag around the text, with the same name:

```php
<h1<?= $v->editable('hero.title') ?>><?= $v->text('hero.title') ?></h1>
```

In the editor, people can now click the heading and type. On the live site `editable()` prints nothing, so visitors’ pages have no trace of it.

For text with bold, links and lists, add `'html'`:

```php
<div<?= $v->editable('body', 'html') ?>><?= $v->html('body') ?></div>
```

| What | Mark it with | Print it with |
| --- | --- | --- |
| Plain text | `editable('name')` | `text('name')` |
| Text with bold, links and lists | `editable('name', 'html')` | `html('name')` |
| The page’s title | `editable('title')` | `title()` |
| A text every page shares | `editableGlobal('footer')` | `global('footer')` |
| A picture | Nothing extra | `image('name')` |

## Pictures

`$v->image('hero.image')` prints the whole `<img>` tag. People replace the picture by clicking it, and Lou makes smaller copies for phones by itself.

```php
<?= $v->image('hero.image', class: 'hero__img', ratio: '3:2', lazy: false) ?>
```

- `ratio` is the shape your design shows the picture in. The editor then offers to crop new pictures to it.
- `lazy: false` is for pictures at the top of the page, which should load at once.

In the page’s file, a picture is an object with the file’s address and a description for people who can’t see it: `{"src": "/assets/img/loaf.svg", "alt": "A round loaf"}`.

## Things that repeat

Cards, steps, opening hours: put them in a list, and mark each one with `$v->item()`. Editors can then copy, move and delete them.

```php
<?php foreach ($v->field('products', []) as $i => $product): ?>
  <article<?= $v->item("products.$i") ?>>
    <h2<?= $v->editable("products.$i.name") ?>><?= $v->text("products.$i.name") ?></h2>
  </article>
<?php endforeach ?>
```

`$i` is the number of the card, starting at 0. New cards are copies of an existing one, so a list needs at least one to begin with.

## The whole home page

With all of that, the bakery’s home page looks like this. `site/templates/home.php`:

```php
<?php $v->layout('layout') ?>
<section class="hero">
  <h1<?= $v->editable('hero.title') ?>><?= $v->text('hero.title') ?></h1>
  <p<?= $v->editable('hero.text') ?>><?= $v->text('hero.text') ?></p>
  <?= $v->image('hero.image', class: 'hero__img', ratio: '3:2', lazy: false) ?>
  <a class="button" href="<?= $v->url('visit') ?>">Visit us</a>
</section>
<section class="products">
  <?php foreach ($v->field('products', []) as $i => $product): ?>
    <article<?= $v->item("products.$i") ?>>
      <h2<?= $v->editable("products.$i.name") ?>><?= $v->text("products.$i.name") ?></h2>
      <p<?= $v->editable("products.$i.text") ?>><?= $v->text("products.$i.text") ?></p>
    </article>
  <?php endforeach ?>
</section>
```

And its texts, `site/content/pages/home/en.json`:

```json
{
  "title": "Bread worth getting up for",
  "menu_label": "Home",
  "description": "Example Bakery bakes sourdough, rolls and cakes every morning in the middle of Example Town.",
  "template": "home",
  "fields": {
    "hero": {
      "title": "Bread worth getting up for",
      "text": "Sourdough, rolls and cakes, out of the oven at seven.",
      "image": { "src": "/assets/img/loaf.svg", "alt": "A round loaf of bread" }
    },
    "products": [
      { "name": "Sourdough", "text": "Flour, water, salt and two days of patience." },
      { "name": "Rolls", "text": "Six kinds, warm until nine." }
    ]
  }
}
```

The drawing it shows, `site/assets/img/loaf.svg`:

```html
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 200" width="300" height="200">
  <rect width="300" height="200" fill="#f7f0e2"/>
  <ellipse cx="150" cy="115" rx="95" ry="55" fill="#b9702a"/>
  <path d="M100 95q15 15 5 35M145 85q15 20 5 50M190 95q15 15 5 35" stroke="#f7f0e2" stroke-width="6" fill="none"/>
</svg>
```

The other template gets its marks too. `site/templates/page.php`:

```php
<?php $v->layout('layout') ?>
<h1<?= $v->editable('title') ?>><?= $v->title() ?></h1>
<div<?= $v->editable('body', 'html') ?>><?= $v->html('body') ?></div>
```

## Try the editor

`serve` shows only the pages. For the admin and the editor, build the site, add a user and start PHP’s own web server:

```sh
php lou build
php lou user add alex --role=admin
php -S localhost:8000 -t public
```

Log in at `http://localhost:8000/_lou/admin.php` and open a page under **Pages**.

<details><summary>Fields that have no place on the page</summary>

Sometimes a page needs a value that isn’t visible, such as a date or a choice between two layouts. Describe the fields of a template in `site/fields/<template>.json`, and editors get a form with all of them:

```json
{
  "fields": {
    "opens": { "type": "date", "label": "Opening day" },
    "layout": { "type": "select", "options": ["wide", "narrow"] }
  }
}
```

Lou then also checks the values, and stops a build when one doesn’t fit. [Field types](../reference/field-types.md) lists what you can use.

</details>

<details><summary>Starting points for new pages</summary>

Under **Pages → Add a page**, people can start from any page type you define in `site/page-types/`. This one is `product.json`:

```json
{
  "label": "Product",
  "help": "A page for one kind of bread.",
  "template": "page",
  "parent": "visit",
  "fields": { "body": "<p>What is in it, and when is it ready?</p>" }
}
```

Without page types, Lou offers one blank page, if the site has a `templates/page.php`.

</details>

## Next

News, jobs or team members are better kept as entries of their own. See [Lists and custom fields](lists-and-custom-fields.md).
