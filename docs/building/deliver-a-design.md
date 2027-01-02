# Deliver a design

Your site is ready on your computer. This page is about getting it to the server, and about sending changes later, when other people already edit the site there.

## The first time

1. Zip the `site` folder.
2. [Install Lou](../install.md) on the server.
3. When the installer asks what to start from, choose **Upload a site** and pick your zip.

The installer takes everything: templates, styles, texts and settings. A zip of a whole repository works too, as long as it has a `site/` folder in it. On GitHub, that is **Code → Download ZIP**.

## Later changes

From now on, the texts on the server are the real ones, because people edit them there. So a new design brings only templates and assets, and leaves texts, pictures and the menu alone.

1. Zip the `site` folder again.
2. Upload it under **Theme**.
3. Look at the result under **Review**, and publish it.

Was a template changed on the server since your last upload? Then Lou keeps the server’s version and tells you. The design that was there before stays under **Theme → Themes**, so you can go back to it.

| Way | How it works |
| --- | --- |
| Upload a zip | As above. Nothing to set up |
| Git | The server fetches your repository. See [Deploy with Git](../deploy-cpanel.md) |
| An assistant | It changes the files on the server, in a draft. See [Connect an assistant](../assistants/connect-an-assistant.md) |

## Before you send it

- Run `php lou build` and read what it prints. There should be no warnings.
- Open each page on a phone, or in a narrow window.
- Log in and click through the texts in the editor. Is everything people need to change marked?
- Try a very long title and a card without a picture.

## What a template may do

Templates run on the server during a build. Lou checks templates that come from a zip or from an assistant, and refuses the ones that do more than lay out a page.

- Allowed: `if`, `foreach`, variables, everything `$v` has, and common functions for texts, lists, numbers and dates.
- Refused: reading or writing files, network, databases, `include`, classes and functions of your own.

To use one template inside another, call `$v->partial()`. [Template helpers](../reference/template-helpers.md#php-functions) lists the PHP functions.

Files you put on the server yourself, over FTP or with Git, aren’t checked.

<details><summary>Letting people choose the look</summary>

A theme can offer choices, such as colours or a typeface. They appear under **Theme → Options**. Describe them in `site/templates/theme.json`; the first choice is the default:

```json
{
  "options": {
    "colours": {
      "label": "Colours",
      "choices": {
        "brown": { "label": "Brown", "colours": ["#ffffff", "#8a4b0c"] },
        "green": { "label": "Green", "colours": ["#ffffff", "#2a6138"] }
      }
    }
  }
}
```

The layout prints the choice, and the stylesheet does the rest:

```php
<html lang="<?= $v->lang() ?>" data-colours="<?= $v->option('colours') ?>">
```

</details>

<details><summary>Small changes to the look</summary>

Under **Theme → Custom CSS**, an administrator can add a few lines of CSS to every page. They are kept apart from the theme, so a new design doesn’t remove them.

</details>

<details><summary>Outside scripts, such as statistics</summary>

Don’t put them in a template. The security rules of the live site block scripts from other addresses. An administrator adds them under **Settings → Custom code**, and Lou then allows exactly those.

</details>
