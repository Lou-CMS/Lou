# Keeping it secure

Visitors get finished files. No program or database runs when they open a page, so most of what usually gets attacked on a website isn’t there. What remains is the admin, the forms and the assistant connection.

## What to do

These take a few minutes and matter most.

- **Install updates**, security fixes first. See [Updates](updates.md).
- **Require two-step login for everyone** under **Settings → Security**.
- **Keep the admin’s address secret.** A new site has a random one. On an older site, turn it on under **Settings → Security → Admin address**.
- **Turn MCP on only while you use it.** Choose a time limit, and it switches itself off.
- **Keep a backup somewhere else.** See [Backups and moving a site](backups.md).
- **Look at Dashboard → Site health** now and then. It lists problems and what to do about them.

## What Lou already does

- **Guessing passwords:** after several wrong ones, the login asks for a security check and then pauses that address for an hour. You are never locked out for good.
- **Spam in forms:** a hidden check runs in the visitor’s browser. It needs no outside service. **Settings → Spam protection** has other choices.
- **Assistants** work in a draft and can’t publish. Lou checks every template they write. See [What an assistant can and can’t do](../assistants/what-assistants-can-do.md).
- **Updates** are signed, and Lou refuses a changed one.
- **Private files** such as passwords, the database and backups are outside the public folder.
- **Browser rules** (a content security policy) stop scripts that don’t belong to the site.

## Analytics and other custom code

**Settings → Custom code** adds a script to every page, for analytics or a chat window. Lou allows only what that code needs. Such code can see everything visitors do on the site, so add it only from companies you trust, and mention it in your privacy notice.

## Plugins

Official plugins are signed and can be switched on under **Settings → Plugins**. A plugin from someone else runs with full access to the site. Lou accepts those only after someone with access to the server allows it.

<details><summary>An admin address of its own, and Cloudflare Access</summary>

Under **Settings → Security** the admin can move to another address, such as `admin.example.com`. If that address is behind Cloudflare Access, Lou can also refuse every request that didn’t pass it. Assistants keep using the public address.

</details>

<details><summary>What to check on your server</summary>

- The site uses HTTPS.
- Only the public folder can be reached. `https://example.com/lou/` must not show anything.
- On nginx and Caddy, the security headers need [rules of their own](hosting.md).

</details>

## Found a security problem in Lou?

Please don’t open a public issue. Use **Report a vulnerability** on the [Security page on GitHub](https://github.com/Lou-CMS/Lou/security).
