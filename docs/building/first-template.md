# Your first template

This page builds a small site from an empty folder: a bakery with two pages. It takes about fifteen minutes. The next pages add to the same example.

You need PHP 8.3 or newer on your computer. `php -v` in a terminal shows the version.

## 1. Get Lou

Download `lou-<version>.zip` from the [releases page](https://github.com/Lou-CMS/Lou/releases) and unpack it. You get one folder, `lou`. Rename it to `bakery`.

In it, create an empty folder `site`. Everything below goes in there.

<details><summary>Keeping the site in Git</summary>

Make a repository that holds only `site/`, and add Lou to it as a submodule. Then the repository also remembers which version of Lou the site uses.

```sh
git submodule add https://github.com/Lou-CMS/Lou.git lou
php lou/lou serve --root=.
```

This shows the pages. The admin doesn’t run in this arrangement, so use the folder above to try the editor. Keep `var/`, `public/`, `plugins/` and `.env.php` out of Git with a `.gitignore`.

</details>

## 2. Name the site

`site/config.json`:

```json
{
  "format": 2,
  "name": "Example Bakery",
  "base_url": "https://bakery.example",
  "languages": ["en"]
}
```

`site/menu.json`:

```json
["home", "visit"]
```

`site/content/site/en.json` holds the texts every page shares:

```json
{
  "company": "Example Bakery",
  "address": "1 Example Street, Example Town",
  "footer": "Baked fresh every morning."
}
```

## 3. Write the pages

`site/content/pages/home/en.json`:

```json
{
  "title": "Bread worth getting up for",
  "menu_label": "Home",
  "description": "Example Bakery bakes sourdough, rolls and cakes every morning in the middle of Example Town.",
  "template": "home",
  "fields": {
    "hero": {
      "title": "Bread worth getting up for",
      "text": "Sourdough, rolls and cakes, out of the oven at seven."
    }
  }
}
```

`site/content/pages/visit/en.json`:

```json
{
  "slug": "visit-us",
  "title": "Visit us",
  "description": "Where to find Example Bakery, when it is open, and how to order bread for the weekend.",
  "template": "page",
  "fields": {
    "body": "<p>We are open from <strong>7 to 18</strong>, Tuesday to Sunday.</p>"
  }
}
```

The folder’s name is the page’s id. The `slug` is its address. What goes under `fields` is up to you: a template asks for it by name.

## 4. Write the layout

The layout is what every page has in common. `site/templates/layout.php`:

```php
<!doctype html>
<html lang="<?= $v->lang() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?= $v->head() ?>
<link rel="stylesheet" href="<?= $v->asset('css/site.css') ?>">
</head>
<body>
<header>
  <a href="<?= $v->url('home') ?>"><?= $v->global('company') ?></a>
  <nav>
    <?php foreach ($v->menu() as $item): ?>
      <a href="<?= $item->url() ?>"<?= $item->active() ? ' aria-current="page"' : '' ?>><?= $item->title() ?></a>
    <?php endforeach ?>
  </nav>
</header>
<main>
<?= $v->content() ?>
</main>
<footer><?= $v->global('footer') ?></footer>
<?= $v->scripts() ?>
</body>
</html>
```

Three lines in it do a lot:

- `$v->head()` prints the title, the description and everything search engines and link previews need.
- `$v->content()` is the place where the page itself goes.
- `$v->scripts()` adds scripts only on pages that need one, such as pages with a form.

## 5. Write the two templates

`site/templates/home.php`:

```php
<?php $v->layout('layout') ?>
<section class="hero">
  <h1><?= $v->text('hero.title') ?></h1>
  <p><?= $v->text('hero.text') ?></p>
  <a class="button" href="<?= $v->url('visit') ?>">Visit us</a>
</section>
```

`site/templates/page.php`:

```php
<?php $v->layout('layout') ?>
<h1><?= $v->title() ?></h1>
<?= $v->html('body') ?>
```

`$v` is the only thing a template gets, and it does all the work. `hero.title` means: in `fields`, take `hero`, and in it `title`.

Use `text()` for plain text and `html()` for text with bold, links and lists. Both make sure that nothing an editor types can break the page.

## 6. Add some style

`site/assets/css/site.css`:

```css
body { font: 1.1rem/1.6 system-ui, sans-serif; max-width: 60rem; margin: 0 auto; padding: 1rem; color: #33241a; }
nav a { margin-right: 1rem; }
[aria-current] { font-weight: 700; }
.button { display: inline-block; padding: .6rem 1.2rem; border-radius: .4rem; background: #8a4b0c; color: #fff; }
```

## 7. Look at it

In the `bakery` folder:

```sh
php lou serve
```

Open `http://localhost:8000`. After a change, stop it with Ctrl+C and start it again.

Made a mistake? The build stops and says which file is wrong and why. It also prints tips about search engines, on lines that start with `seo:`. They never stop anything.

<details><summary>Good to know about templates</summary>

- **No `style="…"` and no inline scripts.** The live site’s security rules block them. Put styles in a CSS file and scripts in a JS file under `assets/`, and link both with `$v->asset()`.
- **Link by page id.** `$v->url('visit')` always gives the right address. If the page doesn’t exist, the build stops and tells you.
- **Labels can live in one place.** “Visit us” is typed into the template above. On a site in more than one language, put it into `content/strings/en.json` and print it with `$v->t('visit.button')`.
- **Parts you use often** go into `templates/partials/`. `$v->partial('header')` prints `templates/partials/header.php`.

</details>

## Next

The texts on these pages can’t be changed in the editor yet. [Make things editable](make-things-editable.md) fixes that.
