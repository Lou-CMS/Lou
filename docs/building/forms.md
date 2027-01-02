# Forms

A form is described in the settings and drawn by a template. Lou checks what visitors send, keeps it, emails it and holds back spam. This page adds a way to order bread to the bakery from [Your first template](first-template.md).

Forms need the **Forms plugin**. The web installer offers it. Otherwise switch it on under **Settings → Plugins**, or on your own computer:

```sh
php lou plugin install forms
php lou plugin enable forms
```

## 1. Describe the form

Forms are in the settings, under `forms`. `site/config.json`:

```json
{
  "format": 2,
  "name": "Example Bakery",
  "base_url": "https://bakery.example",
  "languages": ["en"],
  "forms": {
    "order": {
      "fields": {
        "name": "required|max:100",
        "email": "required|email",
        "message": "required|max:2000",
        "consent": "accepted"
      },
      "actions": [
        { "type": "store" },
        { "type": "email", "to": ["orders@example.com"], "subject": "Order from {name}" }
      ],
      "success": { "page": "thank-you" }
    }
  }
}
```

`order` is the form’s id. Each field has its rules, separated by `|`. What goes on after that:

| Action | What it does |
| --- | --- |
| `store` | Keeps the message in the admin, under **Forms**. Put it first, so nothing is lost when an email fails |
| `email` | Sends it to the addresses in `to`. A reply goes to the visitor |
| `webhook` | Passes it on to another service |
| `subscribe` | Adds the visitor to a newsletter, with the Newsletter plugin |

An administrator can choose other places under **Forms → Settings**, without touching the files. That choice then counts.

## 2. Draw it

`site/templates/order.php`:

```php
<?php $v->layout('layout') ?>
<h1<?= $v->editable('title') ?>><?= $v->title() ?></h1>
<form<?= $v->forms->attrs('order') ?>>
  <?= $v->forms->fields('order') ?>
  <p><label>Name <input name="name" required maxlength="100" autocomplete="name"></label></p>
  <p><label>Email <input type="email" name="email" required autocomplete="email"></label></p>
  <p><label>What would you like? <textarea name="message" required maxlength="2000" rows="5"></textarea></label></p>
  <p><label><input type="checkbox" name="consent" value="1" required> You may use my details to answer me</label></p>
  <?= $v->forms->captcha('order') ?>
  <button class="button">Send</button>
  <p data-status role="status" aria-live="polite"></p>
</form>
```

The HTML is yours. Lou needs only these:

- `attrs()` in the `<form>` tag says where the form goes.
- `fields()` adds the hidden fields Lou needs, and a trap for spam programs.
- `captcha()` is the place for an extra spam check. It prints nothing while the built-in check is in use, but keep it, so an administrator can switch to another one.
- Each `name` is the same as in the settings.
- The element with `data-status` shows the answer. Without it, Lou adds one.

The layout has to print `$v->scripts()` at the end. Yours does, if it comes from [Your first template](first-template.md).

## 3. Add the two pages

`site/content/pages/order/en.json`:

```json
{
  "slug": "order",
  "title": "Order bread",
  "description": "Tell Example Bakery what you would like and when, and your bread will be waiting for you.",
  "template": "order"
}
```

`site/content/pages/thank-you/en.json`:

```json
{
  "slug": "thank-you",
  "title": "Thank you for your order",
  "description": "Example Bakery has your order. An answer comes by email, usually on the same day.",
  "template": "page",
  "noindex": true,
  "fields": { "body": "<p>We will write to you today.</p>" }
}
```

With JavaScript, the visitor stays on the page and sees a short message. Without it, they get to the thank-you page.

`site/menu.json`:

```json
["home", "news", "order", "visit"]
```

## Try it

On your own computer you can see the form, but not send it: PHP’s own web server doesn’t know the address it goes to. Try it once the site is on a server.

Emails go out when an administrator has entered a mail server under **Settings → Email**. Until then, messages are only kept in the admin.

<details><summary>All field rules</summary>

| Rule | The value must be |
| --- | --- |
| `required` | Filled in |
| `accepted` | Ticked, for a checkbox such as consent |
| `email` | An email address |
| `phone` | A phone number |
| `url` | A web address |
| `min:5`, `max:200` | At least or at most that many characters |
| `in:small,large` | One of these, for a choice |
| `file` | A file, with the Form uploads plugin |

Lou checks them on the server. The attributes in the HTML, such as `required`, only help the visitor earlier.

</details>

<details><summary>More settings for a form</summary>

| Key | What it does |
| --- | --- |
| `success_message` | The label shown after sending, instead of `form.success` |
| `captcha` | `builtin` (the default), `turnstile`, `recaptcha` or `none` |
| `rate_limit` | `{"max": 5, "window": 600}`: how many messages one visitor may send in how many seconds |
| `min_seconds` | Answers sent faster than this are treated as spam. 3 by default |
| `require_token` | `true` refuses visitors without JavaScript, which also stops simpler spam programs |
| `keep_files_days` | After how many days uploaded files are deleted, with the Form uploads plugin |
| `destination` | Sends the form straight to an outside form service, such as `{"service": "formspree", "id": "xyzabcd"}` |

An administrator sets the spam check and the limit under **Settings → Spam protection**, and everything about where messages go under **Forms → Settings**. What is set there counts.

</details>

<details><summary>Newsletter and other services</summary>

A newsletter form keeps the address and passes it on:

```json
"actions": [
  { "type": "store" },
  { "type": "subscribe", "provider": "mailerlite", "group": "123456" }
]
```

`provider` is `mailchimp` (with `list`), `mailerlite` (with `group`) or `webhook`. The key of the service is entered in the admin, or goes into `.env.php`. Never put it in the settings of the site.

A webhook has a name here, and its address in `.env.php` under `webhooks`: `{ "type": "webhook", "webhook": "orders" }`.

</details>

<details><summary>Different people for different topics</summary>

An email can go to the address that fits a choice in the form. The field `topic` needs an `in:` rule:

```json
{ "type": "email",
  "to": ["info@example.com"],
  "to_by": { "field": "topic", "map": { "wedding": "cakes@example.com" } } }
```

Anything that isn’t in the map goes to the address in `to`.

</details>

<details><summary>The words of the messages</summary>

“Thank you, your message has been sent” and the error messages are labels in `site/content/strings/en.json`, such as `form.success` and `form.error.required`. Lou has its own in English, Hungarian and German, so you only need to write the ones you want to change. Other languages need all of them.

The error messages name the field. Lou takes that name from a label such as `form.name`, or from the field itself.

To give one form its own message, add `"success_message": "order.success"` to it, and the label `order.success` to the strings.

</details>

<details><summary>Sites without PHP</summary>

A site on GitHub Pages or a similar host can’t receive forms. An outside form service can: see [Hosting without PHP](../running/hosting.md#hosting-without-php). For that, print field names with `$v->forms->name('order', 'email')`, because each service has names of its own.

</details>

## Next

[Languages and search engines](languages-and-search-engines.md)
