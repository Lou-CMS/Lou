# Field types

What a field can hold. You use these in collections (`site/collections/`), terms (`site/taxonomies/`) and in the fields of pages (`site/fields/`). [Lists and custom fields](../building/lists-and-custom-fields.md) shows them at work.

```json
"fields": {
  "lead": "textarea",
  "price": { "type": "number", "min": 0, "label": "Price in euros", "required": true }
}
```

If a field needs nothing but its type, the name of the type is enough.

## Text

| Type | For | Print it with |
| --- | --- | --- |
| `text` | One line | `text()` |
| `textarea` | Several lines, without formatting | `text()` |
| `rich` | Text with bold, links, lists and tables | `html()` |
| `html` | Ready-made HTML, such as a complicated table. Scripts and styles are removed | `markup()` |
| `email` | An email address | `text()` |
| `url` | A web address | `text()` |

`"max": 200` limits the length of `text`, `textarea`, `rich` and `html`.

## Numbers, dates and choices

| Type | For | Extra settings |
| --- | --- | --- |
| `number` | A number | `min`, `max`, `step` |
| `date` | A day, stored as `2026-12-31` | |
| `datetime` | A day and time, stored as `2026-12-31T09:30` | |
| `boolean` | Yes or no | |
| `select` | A choice from a list | `options`, `multiple` |

Print a date with `date()` and the others with `text()`. For `boolean`, use `if ($v->field('featured'))`.

The options of a `select` are a list, or values with labels:

```json
"size": { "type": "select", "options": { "s": "Small", "l": "Large" } }
```

With `"multiple": true`, people can tick more than one, and the value is a list.

## Pictures and files

| Type | For | Extra settings | Print it with |
| --- | --- | --- | --- |
| `image` | One picture | `ratio`, such as `"16:9"`: the form then offers to crop to it | `image()` |
| `gallery` | Several pictures | | A loop with `image("photos.$i")` |
| `file` | A file to download: PDF, Office and text files, zip, audio | `accept`, such as `["pdf"]` | `file()` |
| `video` | A video file: mp4, webm, ogv or mov | | `video()` |
| `oembed` | A YouTube, Vimeo, Spotify or SoundCloud address | `providers`, such as `["youtube"]` | `embed()` |

<details><summary>How they are stored</summary>

| Type | Value |
| --- | --- |
| `image` | `{"src": "/assets/uploads/loaf.webp", "alt": "A round loaf"}` |
| `gallery` | A list of images |
| `file` | `{"src": "/assets/uploads/menu.pdf", "label": "Our menu"}`. `label` is optional |
| `video` | `{"src": "/assets/uploads/oven.mp4", "poster": {"src": "/assets/uploads/oven.webp"}}`. `poster` is optional |
| `oembed` | `{"url": "https://vimeo.com/…", "title": "In the bakery"}`. `title` is optional |

The files are always under `/assets/`.

</details>

## Links and connections

| Type | For | Extra settings |
| --- | --- | --- |
| `link` | A link to a page of the site or another address, with a label | |
| `entry` | An entry of another collection, such as an author | `collection` (needed), `multiple` |

A `link` is stored as `{"page": "visit", "label": "Visit us"}` or `{"href": "https://example.com", "label": "Example"}`. Print the label with `text('more.label')` and the address of a page with `url($v->field('more.page'))`.

For `entry`, use `$v->entry()`, or `$v->related()` with `multiple`.

## Fields with fields inside

| Type | For | Extra settings |
| --- | --- | --- |
| `list` | Rows that repeat, such as opening hours | `fields` (needed), `min` and `max` rows |
| `group` | A few fields that belong together | `fields` (needed) |

```json
"hours": {
  "type": "list",
  "max": 7,
  "fields": { "day": "text", "open": "text" }
}
```

They can be inside each other, two levels deep.

## Settings every field can have

| Key | What it does |
| --- | --- |
| `label` | The name in the form. Without it, Lou uses the field’s own name |
| `help` | A line of explanation under it |
| `required` | `true`: can’t be left empty |
| `translate` | `false`: the same value in every language. Only in collections |

`label` and `help` can be one text, or one for each language of the admin: `{"en": "Price", "de": "Preis"}`.

Names of fields use small letters, digits and `_`, and start with a letter.

Lou checks every value, whoever writes it: an editor, an assistant, or you in a file. A value that doesn’t fit stops the build, with the name of the file and the field.
