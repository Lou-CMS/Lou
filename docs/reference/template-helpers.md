# Template helpers

Everything a template can use. New to templates? Start with [Your first template](../building/first-template.md).

A template gets one variable, `$v`. What its helpers print is safe to put on the page: texts are escaped, and rich text holds only harmless tags. The exceptions are marked.

Arguments with a value in this list, such as `class: ''`, are optional. Write their names too, and leave out the ones you don’t need: `class: 'round'`.

## Page and layout

| Helper | What it gives |
| --- | --- |
| `$v->layout('layout')` | Wraps the page in `templates/layout.php`. Goes on the first line |
| `$v->content()` | In a layout: the page itself |
| `$v->partial('header', vars: [])` | Prints `templates/partials/header.php`. `vars` become variables in it |
| `$v->head()` | Everything for `<head>`: title, description, link previews, search engine data |
| `$v->scripts()` | The scripts this page needs. Goes before `</body>` |
| `$v->title()` | The page’s title, for headings |
| `$v->description()` | The page’s description |
| `$v->lang()` | The page’s language, such as `en` |
| `$v->asset('css/site.css')` | The address of a file in `site/assets/`. It changes when the file does, so browsers never show an old one |
| `$v->option('colours')` | What was picked under **Theme → Options** |
| `$v->mode` | `live`, `preview` or `edit`: what kind of build this is |
| `$v->metaTitle()` | Only the text of `<title>`. `head()` includes it |
| `$v->seoLinks()` | `head()` without title and description, for older layouts |

## Fields

The first argument is the field’s name. Use dots for fields inside others: `hero.title`, `products.0.name`.

| Helper | What it gives |
| --- | --- |
| `$v->text('lead', default: '')` | Plain text |
| `$v->html('body')` | Rich text: bold, links, lists, tables |
| `$v->markup('snippet')` | A field of the type `html`, with more tags than rich text |
| `$v->has('photo')` | Whether the field has something in it |
| `$v->field('products', default: null)` | The value as it is stored, for `if` and `foreach`. Not safe to print: use `$v->e()` |
| `$v->e($value)` | Makes any text safe to print |
| `$v->date('date', format: 'long')` | A date in the page’s language. Formats: `long`, `short`, `day` (without the year), `iso` |
| `$v->dateOf($value, format: 'long')` | The same for a date that isn’t a field of this page |
| `$v->raw('code')` | The value without any protection. Avoid it |

## Pictures, files and video

| Helper | What it gives |
| --- | --- |
| `$v->image('photo', class: '', lazy: true, ratio: '', sizes: '')` | The `<img>` tag, with smaller copies for small screens. Editable by itself |
| `$v->img($picture, class: '', lazy: true, sizes: '')` | The same for a picture that isn’t a field of this page |
| `$v->file('menu', class: '', text: '')` | A link to a file people can download |
| `$v->fileType('menu')` | `PDF` |
| `$v->fileSize('menu')` | `1.4 MB` |
| `$v->video('intro', class: '')` | A video from the site’s own files |
| `$v->embed('trailer', class: '')` | A YouTube, Vimeo, Spotify or SoundCloud player. Nothing is loaded from there until the visitor clicks |

<details><summary>What sizes and ratio do</summary>

`sizes` tells the browser how wide the picture is shown, so it can pick the smallest copy that is good enough: `sizes: '(min-width: 48rem) 50vw, 100vw'` means half the window on large screens, all of it on small ones. Without it, pictures further down the page are measured by the browser, where it can.

`ratio` is for the editor only. It offers to crop new pictures to that shape, such as `16:9`.

</details>

## For the editor

These print nothing on the live site.

| Helper | What it does |
| --- | --- |
| `$v->editable('hero.title', type: 'text', ratio: '')` | Makes the element’s text editable. Use the type `'html'` for rich text |
| `$v->item("products.$i")` | Marks one item of a list, so it can be copied, moved and deleted |
| `$v->editableGlobal('footer')` | Makes a text from **Site details** editable. It changes on every page |

## Links, menu and languages

| Helper | What it gives |
| --- | --- |
| `$v->url('visit', lang: null)` | The address of a page, by its id. The build stops if there is no such page |
| `$v->absoluteUrl('visit', lang: null)` | The same with `https://` and the domain |
| `$v->menu()` | The menu, as a list of [items](#list-items) |
| `$v->children(parentId: null)` | The pages below this one, as a list of items |
| `$v->alternates()` | This page in every language. Each has `['lang']`, `['url']`, `['absolute']` and `['current']` |
| `$v->t('news.more', replace: [])` | A label from `content/strings/`. `replace` fills in `{name}` |

## Shared texts

They are in `content/site/<language>.json`, and people edit them under **Pages → Site details**.

| Helper | What it gives |
| --- | --- |
| `$v->global('company', default: '')` | The text |
| `$v->hasGlobal('logo')` | Whether it is filled in |
| `$v->globalImage('logo', class: '', lazy: false, ratio: '')` | A shared picture |

## Collections

| Helper | What it gives |
| --- | --- |
| `$v->entries(collection: '', limit: 0, term: '', sort: '', where: [], offset: 0, unlisted: false)` | Entries, as a list of [items](#list-items). Without a collection: those of the page’s own `list` |
| `$v->pagination()` | For lists with several pages: `['current']`, `['total']`, `['prev']`, `['next']` and `['pages']` |
| `$v->prev()`, `$v->next()` | On an entry: the one before and after it, or nothing |
| `$v->entry('author')` | The entry a field points to, or nothing |
| `$v->related('authors')` | The entries a field points to, as a list |
| `$v->terms('topic', all: false)` | The terms of this entry. With `all: true`, every term |
| `$v->term()` | On the page of a term: that term |
| `$v->feed('news')` | The address of the collection’s feed, or an empty text |

`term` is written as `'topic:bread'`. `where` takes field names and values: `['featured' => true]`.

Helpers that can give nothing need a `?` before the next arrow: `$v->next()?->title()`.

## List items

What you get from `entries()`, `menu()`, `children()`, `terms()`, `related()`, `entry()`, `prev()`, `next()` and `term()`. Here it is called `$item`:

| Helper | What it gives |
| --- | --- |
| `$item->title()` | The title, or the label in a menu |
| `$item->label()` | The short name for menus |
| `$item->url()` | Its address. Empty when it has no page of its own |
| `$item->description()` | Its description |
| `$item->id()` | Its id |
| `$item->active()` | In a menu: whether it is the page being shown |
| `$item->children()` | In a menu: the items below it |
| `$item->terms('topic')` | The terms of an entry |
| `$item->collection()` | The collection an entry belongs to |
| `$item->count()` | How many entries a term has |
| `$item->parent()` | The id of the term above it |
| `$item->taxonomy()` | On the page of a term: its taxonomy |

For its fields, an item has the same helpers as the page: `$item->text()`, `$item->html()`, `$item->markup()`, `$item->has()`, `$item->field()`, `$item->date()`, `$item->image()`, `$item->file()`, `$item->fileType()`, `$item->fileSize()`, `$item->video()` and `$item->embed()`. Items in a menu have no fields.

Older templates read items as `$item['title']`. That keeps working.

## Search

| Helper | What it gives |
| --- | --- |
| `$v->search()` | A search box |
| `$v->searchResults()` | All results, for the page with the template `search` |

## Forms and other plugins

These work while the plugin is switched on.

| Helper | What it gives |
| --- | --- |
| `$v->forms->attrs('order')` | The attributes of the `<form>` tag |
| `$v->forms->fields('order')` | The hidden fields every form needs |
| `$v->forms->captcha('order')` | The spam check, if it has something to show |
| `$v->forms->name('order', 'email')` | The name a field has at an outside form service |
| `$v->lightbox->image('photo', group: '')` | Like `$v->image()`, and opens full screen. It takes the same arguments |
| `$v->lightbox->img($picture, group: '')` | Like `$v->img()`, and opens full screen |
| `$v->lightbox->gallery(group: '')` | For a tag around pictures: all of them open full screen |

See [Forms](../building/forms.md) for a whole form.

## About the page and the site

For decisions in a template, such as a class that only one page gets. These values are as stored, so print them through `$v->e()`.

| Value | What it is |
| --- | --- |
| `$v->page->id` | The page’s id. Further pages of a list have `~2` and so on at the end |
| `$v->page->baseId()` | The id without that |
| `$v->page->kind` | `page`, `entry` or `term` |
| `$v->page->template` | The name of its template |
| `$v->page->parent` | The id of the page above it |
| `$v->page->pageNo` | Which page of a list this is |
| `$v->page->lang`, `$v->page->slug` | Its language and the last part of its address |
| `$v->page->title`, `$v->page->menuLabel`, `$v->page->description` | Its texts |
| `$v->page->fields` | All its fields |
| `$v->page->data` | Everything in its file |
| `$v->page->visibility` | `live`, `unlisted` or `hidden` |
| `$v->page->isListed()`, `$v->page->isHidden()` | Whether it is live, and whether it is hidden |
| `$v->page->isSpecial()` | Whether it is an error or maintenance page |
| `$v->site->page('visit', lang: null)` | Another page, with the same values, or nothing |
| `$v->site->globals(lang: null)` | All shared texts |

## PHP functions

Templates that come from an assistant or an uploaded zip may use only these PHP functions.

<details><summary>All of them</summary>

- **Texts:** `strlen`, `mb_strlen`, `substr`, `mb_substr`, `strtolower`, `strtoupper`, `mb_strtolower`, `mb_strtoupper`, `ucfirst`, `lcfirst`, `ucwords`, `trim`, `ltrim`, `rtrim`, `str_contains`, `str_starts_with`, `str_ends_with`, `str_replace`, `str_pad`, `str_repeat`, `sprintf`, `number_format`, `nl2br`, `htmlspecialchars`, `strip_tags`, `wordwrap`, `implode`, `explode`, `join`, `strpos`, `mb_strpos`, `str_word_count`, `strrev`, `urlencode`, `rawurlencode`
- **Lists:** `count`, `array_slice`, `array_chunk`, `array_keys`, `array_values`, `array_merge`, `array_reverse`, `in_array`, `array_key_exists`, `array_key_first`, `array_key_last`, `array_column`, `array_combine`, `array_flip`, `array_unique`, `array_sum`, `array_fill`, `range`, `min`, `max`, `sort`, `rsort`, `ksort`, `krsort`, `asort`, `arsort`
- **Numbers, types and dates:** `round`, `floor`, `ceil`, `abs`, `intval`, `floatval`, `boolval`, `strval`, `is_array`, `is_string`, `is_int`, `is_numeric`, `is_bool`, `date`, `gmdate`, `time`, `mktime`, `checkdate`

</details>

`isset`, `empty`, `if`, `foreach`, `for`, `while` and `match` work too. Not allowed are functions and classes of your own, `include`, `try`, and anything that reaches files, the network or the server.
