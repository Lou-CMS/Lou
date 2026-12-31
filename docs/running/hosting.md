# Hosting and web servers

This page is about Lou on a server. [Lou Desktop](https://lou.fodi.be/desktop/) brings everything it needs, and its sites can go on any host.

## What Lou needs

- **PHP 8.3 or newer** (8.3 to 8.6 are tested), with a few common extensions.
- **Apache or LiteSpeed.** That is what most shared hosting uses. nginx and Caddy should work too, with some setup, but [that is untested](#nginx-and-caddy).
- **A folder outside the public one.** Lou’s own files must not be reachable from the web.

That’s all. There is no database server to set up and no program that has to keep running. The cheapest plan with PHP is usually enough.

The installer checks the server for you and lists what is missing. From a terminal, `php lou check` does the same.

<details><summary>PHP extensions</summary>

Needed: `pdo_sqlite`, `gd` (with WebP), `curl`, `mbstring`, `zip`, `dom` and `openssl`.

Recommended: `sodium` (checks the signature of updates), `intl` and `exif`.

Some hosts block PHP functions such as `curl_exec`. **Dashboard → Site health** says which ones are blocked and what doesn’t work because of it.

</details>

## Where the files go

```
lou/            next to the public folder, never inside it
  site/         your site: texts, pictures, templates
  var/          database, users, drafts, backups
  .env.php      passwords and keys, if you use it
  public/       the finished site: point the domain here
```

If your host always uses `public_html`, Lou can build into that. See [Install Lou](../install.md).

## nginx and Caddy

> **Not tested yet.** Lou is developed and used on Apache and LiteSpeed. Do you run it on nginx or Caddy? Reports are welcome, also when everything works: [open an issue on GitHub](https://github.com/Lou-CMS/Lou/issues).

On Apache and LiteSpeed, Lou writes its rules into `.htaccess` files. nginx and Caddy don’t read those. The pages should work, but these parts need rules in the server’s own configuration:

- redirects, the “not found” page and the security headers,
- the admin’s secret address and the address forms send to,
- signing in with an assistant,
- maintenance mode and the admin bar.

**Maintenance mode** and **Settings → Admin bar** show their lines for nginx and Caddy, ready to copy. For the others, read the `.htaccess` file in the public folder and the one in its `_app` folder: they are the rules to translate. The [specification](../SPEC.md) explains each.

If you can choose, take a host with Apache or LiteSpeed.

## Hosting without PHP

The finished site is plain files, so it can also live on a host without PHP. Many of those are cheap, and GitHub Pages, Cloudflare Pages and similar services have free plans.

`php lou export --out=site.zip` makes a copy of the live site for that. You still need a place where Lou itself runs, on a server or on your own computer. For most people [Lou Desktop](https://lou.fodi.be/desktop/) is easier, because it does both.

What a copy without PHP can’t do: receive forms by itself. Use an outside form service, which you choose under **Forms → Destinations**.

## Several sites

Each site has its own Lou folder, with its own users, content and backups. One server can hold as many as you like.
