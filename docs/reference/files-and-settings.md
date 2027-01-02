# Files and settings

Every file a site can have, and what can be in it. [How a site is put together](../building/how-a-site-is-put-together.md) gives the overview first.

## The files of a site

Everything is in `site/`. Only the first group is needed.

| File | What it holds |
| --- | --- |
| `config.json` | [Settings](#settings) |
| `menu.json` | [The menu](#the-menu) |
| `content/pages/<page>/<language>.json` | [A page](#a-page) |
| `content/site/<language>.json` | Texts every page shares: name, address, footer |
| `content/strings/<language>.json` | Labels of the design and the forms |
| `templates/<name>.php`, `templates/partials/<name>.php` | Templates, and the parts they share |
| `assets/` | Styles, scripts, fonts and pictures. Uploads from the admin go to `assets/uploads/` |

For lists and bigger sites:

| File | What it holds |
| --- | --- |
| `collections/<collection>.json` | [A collection](#a-collection) |
| `content/entries/<collection>/<entry>/<language>.json` | [An entry](#an-entry) in one language |
| `content/entries/<collection>/<entry>/shared.json` | What is the same in all its languages |
| `taxonomies/<taxonomy>.json` | [A set of categories or tags](#a-taxonomy-and-its-terms) |
| `content/terms/<taxonomy>/<language>.json` | The categories or tags themselves |
| `fields/<template>.json` | The fields of the pages that use a template |
| `page-types/<type>.json` | [A starting point](#a-page-type) for new pages |

Written by the admin, and by hand if you like:

| File | What it holds |
| --- | --- |
| `redirects.json` | Old addresses and where they lead |
| `custom.css` | **Theme → Custom CSS** |
| `templates/theme.json`, `theme-options.json` | The choices of a theme, and what was picked |
| `code.json` | **Settings → Custom code**. Assistants can’t change it |
| `plugin-options.json` | Settings of plugins that belong to the site |

Ids, such as the names of pages, entries and templates, use small letters, digits and dashes.

## Settings

```json
{
  "format": 2,
  "name": "Example Bakery",
  "base_url": "https://bakery.example",
  "languages": ["en", "de"],
  "default_language": "en"
}
```

These are in `config.json`. Passwords don’t belong there: enter them in the admin, or put them into `.env.php`.

| Key | What it does | Without it |
| --- | --- | --- |
| `format` | The version of the file format. Lou raises it when an update changes the files. Leave it alone | |
| `name` | The name of the site, where the shared texts have none | `Lou site` |
| `base_url` | The site’s address, with `https://` and nothing after the domain | Empty |
| `languages` | The languages of the site | `["en"]` |
| `default_language` | The language at `/` | `en` |
| `prefix_default` | `true` puts the default language into a folder too, such as `/en/` | `false` |
| `forms` | The forms. See [Forms](../building/forms.md) | None |
| `seo` | [Search engines](#search-engines) | |
| `mail` | `transport` (`smtp` or `log`), `from` and `from_name`. The admin’s **Settings → Email** wins | |
| `captcha` | Public keys of outside spam checks: `turnstile` and `recaptcha`, each with a `site_key`. `recaptcha` also takes `min_score`, the lowest score let through | `min_score`: `0.5` |
| `rate_limit` | How many messages one visitor may send: `{"max": 5, "window": 600}` means 5 in 600 seconds | As shown |
| `allowed_origins` | Other domains whose pages may send to this site’s forms | None |
| `admin` | `image_max_width`: how wide uploaded pictures may be. `repeatable`: templates whose pages contributors may delete too | `1920`, none |
| `search` | `shard_over_kb`: from which size the search index is split up | `300` |
| `history` | `{"keep": 200, "days": 0}`: how many publishes to remember, and for how long (0 is forever). `false` switches it off | As shown |
| `keep_builds` | How many earlier builds to keep for going back | `5` |
| `git` | `{"commit": true}` makes a Git commit after every publish. Lou never pushes | Off |
| `admin_language` | The admin’s language: `en` or `hu` | `en` |
| `output_dir`, `output_swap` | Where the finished site goes. The installer sets these | `public`, `rename` |
| `bridge` | `allowed_origins`: web pages that may talk to the assistant connection | None |
| `updates` | `repo`: another GitHub repository to take updates from | Lou’s own |

Lou warns about a key it doesn’t know, and guesses what you meant. For a note, or a value for tools of your own, start the key with `x-`, such as `"x-note": "Ask before changing the phone number"`. Lou leaves those alone. The same works at the top of a page’s file.

Other settings belong to the server, not to the site: the admin’s address, security, two-step login and the like. They are in the admin under **Settings**, and have no effect in this file.

## Search engines

| Key | What it does | Without it |
| --- | --- | --- |
| `title_pattern` | How titles are put together | `{page} \| {site}` |
| `social_tags` | Title, text and picture for link previews | `true` |
| `structured_data` | Data about the organisation and the page’s place in the site | `true` |
| `share_image` | The picture for pages that have none | None |
| `logo` | The organisation’s logo | None |
| `same_as` | Its profiles elsewhere, as a list of addresses | None |

## The menu

`menu.json` is a list of page ids. For a menu inside the menu, write an object:

```json
["home", { "page": "about", "children": ["team", "jobs"] }, "contact"]
```

The words in the menu come from each page’s `menu_label`, or its title.

## A page

```json
{
  "slug": "visit-us",
  "title": "Visit us",
  "template": "page",
  "fields": { "body": "<p>…</p>" }
}
```

| Key | What it does |
| --- | --- |
| `title` | The title. Needed |
| `template` | The template, without `.php` |
| `slug` | The last part of its address. The page `home` needs none |
| `menu_label` | A shorter name for the menu |
| `description` | The text for search engines |
| `fields` | The texts and pictures of the page, by name |
| `parent` | The id of the page above it. Its address then starts with that page’s |
| `order` | Its place among pages with the same parent. Lower comes first |
| `list` | The entries it lists: `collection`, and optionally `per_page`, `sort`, `term` and `where` |
| `visibility` | `unlisted` (only with the link) or `hidden`. Without it, the page is live |
| `seo_title`, `share_image`, `noindex`, `search` | See [Settings per page](../building/languages-and-search-engines.md#settings-per-page) |
| `sitemap` | `false` leaves it out of the sitemap |

`template`, `parent` and `order` are the same in every language of a page.

Two ids are special: `home` is the home page, and `not-found` is shown when an address doesn’t exist.

## A page type

`label`, `help`, `template`, `parent`, `menu` (`true` ticks “add to the menu”) and `fields` with the texts to begin with. Or `copy`, the id of a page to start from.

## A collection

| Key | What it does |
| --- | --- |
| `label`, `singular` | Its name, and the name of one entry |
| `description` | A note for editors and assistants |
| `base` | The page its entries belong to. Without it, entries have no pages |
| `template` | The template of an entry. Without it, the one named like the collection |
| `sort` | `title`, `order` (by hand), `date` or any other field. `-` in front turns it around |
| `taxonomies` | The categories or tags its entries can have |
| `fields` | The form. See [Field types](field-types.md) |
| `summary` | The text field that is used as the description |
| `feed` | `true`, or how many entries the feed has |
| `schema` | `Article`, `NewsArticle` or `BlogPosting`, for search engines |
| `search` | `false` keeps its entries out of the site’s search |

## An entry

Its language file has the same keys as a page, except those about its place: `slug`, `title`, `description`, `fields`, `seo_title`, `share_image`, `noindex`, `search`, `sitemap`, `menu_label` and `visibility`.

`shared.json` holds what is the same in all languages: `fields` marked with `"translate": false`, `terms` (such as `{"topic": ["bread"]}`), `order` and `visibility`.

## A taxonomy and its terms

| Key | What it does |
| --- | --- |
| `label`, `singular` | Its name, and the name of one term |
| `description` | A note for editors and assistants |
| `base` | The page its terms belong to |
| `path` | The part of the address between that page and the term |
| `nested` | `true`: terms can be below other terms |
| `archive` | `false`: terms have no pages |
| `template` | The template of a term’s page. Without it `term-<taxonomy>`, or `term` |
| `per_page` | Entries on one page of the list. `0` shows all |
| `fields` | Extra fields for terms |
| `editors_add_terms` | Whether editors may add terms |

A term has an id and, in each language, a `name`. Optional are `slug`, `description`, `parent` and `fields`.

## Labels Lou looks for

Lou uses these from `content/strings/` when they are there, and its own words in English, Hungarian or German when not.

| Labels | For |
| --- | --- |
| `form.…` | Messages after sending a form, such as `form.success` and `form.error.email` |
| `error.…` | The error pages, such as `error.404.title` and `error.home` |
| `search.…` | The search box, such as `search.label` and `search.none` |
| `pagination.path`, `pagination.title` | The address and title of a list’s further pages |
| `date.long`, `date.short`, `date.day`, `date.months` | How dates are written |

The site in `starters/example/` of every release has most of them, ready to copy.
