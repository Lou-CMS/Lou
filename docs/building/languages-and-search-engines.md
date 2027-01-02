# Languages and search engines

Lou builds a full set of pages for every language, and tells search engines how they belong together. Most of it happens by itself.

## Adding a language

Name it in `site/config.json`:

```json
{
  "languages": ["en", "de"],
  "default_language": "en"
}
```

Then every file with texts needs a version in it:

- `content/pages/<page>/de.json` for each page, with the same `template`
- `content/site/de.json` for the shared texts
- `content/strings/de.json` for the labels
- `content/entries/<collection>/<entry>/de.json` for entries, if you want them in that language

The default language stays at `/`, and the other one goes to `/de/`. To give every language its own folder, add `"prefix_default": true`.

A page without a version isn’t built in that language, and the build prints a warning. So you can translate page by page.

Copying and translating files is a good job for [an assistant](../assistants/example-requests.md). Editors can translate pages in the admin: see [Languages](../editing/languages.md).

## Switching between languages

`$v->alternates()` lists the versions of the page being built. The link goes to the same page in the other language, not to its home page:

```php
<?php foreach ($v->alternates() as $other): ?>
  <a href="<?= $other['url'] ?>" lang="<?= $other['lang'] ?>"<?= $other['current'] ? ' aria-current="true"' : '' ?>><?= strtoupper($other['lang']) ?></a>
<?php endforeach ?>
```

Lou never sends visitors to a language by itself.

## Labels

Words that belong to the design, such as “Read more”, go into the strings:

```json
{ "news.more": "Read more", "news.count": "{n} articles" }
```

`$v->t('news.more')` prints them in the language of the page. `$v->t('news.count', ['n' => 12])` fills in the number.

## What search engines get

`$v->head()` in the layout is all you need. It prints:

- the title and description of the page
- its one true address, and its versions in other languages
- title, text and picture for link previews in chats and social networks
- data about the organisation, the page’s place in the site, and articles

The build adds `sitemap.xml` and `robots.txt`. Set `base_url` in the settings to the site’s real address, because most of this needs it.

The build also looks for mistakes: a missing description, a title that is too long, a picture without a description. Those are tips, and never stop a build.

## Settings per page

These go into a page’s or entry’s file. Editors have most of them in the editor, under **Search engines**.

| Key | What it does |
| --- | --- |
| `description` | The text under the title in search results |
| `seo_title` | A different title for search engines |
| `share_image` | The picture for link previews. Otherwise it is the first picture of the page |
| `noindex` | `true` keeps the page out of search engines |
| `search` | `false` keeps it out of the site’s own search |

Settings for the whole site, such as the pattern of titles, are under `seo` in [Files and settings](../reference/files-and-settings.md#search-engines).

## When an address changes

Change a page’s `slug`, and Lou redirects the old address to the new one. This also works when a page moves below another one. Nothing to set up, and links between pages keep working, because they use ids.

<details><summary>A search box for the site</summary>

`<?= $v->search() ?>` prints a search box. Searching happens in the visitor’s browser, with an index made by the build, so it needs no service.

For a page with all results, make a page with `"template": "search"`, and print `<?= $v->searchResults() ?>` in `templates/search.php`. Lou brings no styles for either: `.search`, `.search__input`, `.search__list` and `.search-results` are the ones to start with.

</details>

<details><summary>Pages for errors</summary>

When an address doesn’t exist, visitors get the page with the id `not-found`. Make it like any other page. Without it, they get a plain one from Lou.

For other errors, such as a server problem, add `templates/error.php`. It gets the fields `title`, `text` and `home`, the last being the words for a link to the home page.

</details>

## Next

[Deliver a design](deliver-a-design.md)
