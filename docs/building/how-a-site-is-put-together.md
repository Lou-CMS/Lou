# How a site is put together

A Lou site is one folder, `site/`. It holds texts, templates and styles as plain files. Lou turns them into finished HTML pages, and those are what visitors get.

If you know HTML and a little PHP, you can build one. There is nothing to compile and no framework to learn.

## The folder

```
site/
  config.json        settings: name, address, languages, forms
  menu.json          which pages are in the menu, in which order
  content/
    pages/           one folder per page, one file per language
    site/            texts shared by every page, such as the footer
    strings/         labels, such as “Read more” and “Send”
  templates/         how each kind of page is laid out
  assets/            styles, scripts, fonts and pictures
```

Sites with news, jobs or other lists have a few more folders. [Files and settings](../reference/files-and-settings.md) names them all.

## From file to page

One page is a text file and a template.

1. `content/pages/contact/en.json` holds the page’s texts and names its template.
2. `templates/contact.php` says where those texts go.
3. `templates/layout.php` puts the header and footer around it.
4. The **build** writes the result to `public/contact/index.html`.

Templates run only during the build. When a visitor opens the page, the web server sends the finished file, and no PHP runs.

## Texts and design stay apart

Editors change what is in `content/`. They can’t break the layout, because it is in `templates/`, which the editor never touches. You decide which texts they can change, by [marking them in the template](make-things-editable.md).

Pages link to each other by **id**, the name of their folder. The id never changes, so a page can get a new title and a new address without breaking a link.

## Three ways to work

| Way | Good for |
| --- | --- |
| On your own computer | Building a new design. [Your first template](first-template.md) starts here |
| With an assistant | Changing a site that is already live. See [Asking for changes](../assistants/example-requests.md) |
| On the server, over FTP | Small fixes. Then click **Dashboard → Updates → Rebuild the live site** |

However you work, [Deliver a design](deliver-a-design.md) shows how it gets to the live site.

<details><summary>What is next to the site folder</summary>

- `public/` is the finished site. Every build replaces it, so never edit anything there.
- `var/` holds users, drafts, form messages, history and backups. It never goes into Git.
- `.env.php` is for passwords and keys, if you use it. It never goes into Git either.

They all sit in Lou’s own folder, together with `site/`. On a server, only `public/` can be reached from the web.

</details>

<details><summary>Older sites: config.php</summary>

Sites made before the settings moved to `config.json` have a `config.php` with the same settings. Lou still reads it, and turns it into `config.json` when it is updated.

</details>

## Next

[Your first template](first-template.md) builds a small site from an empty folder.
