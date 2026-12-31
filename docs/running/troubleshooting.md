# When something goes wrong

Start with **Dashboard → Site health**. It lists problems in plain words, with what to do. If the site itself looks wrong after a publish, first [take the publish back](../editing/review-and-publish.md), then look for the cause.

## I can’t find the admin

Its address is secret, so a wrong one shows “page not found”. To look it up:

- in a terminal: `php lou admin-url`
- with FTP: open `var/settings.json` and look for `admin_slug`. Your admin is at `https://example.com/_app/` followed by that word.

You can also set an address yourself, in `.env.php`: `'admin_slug' => 'your-secret-address'`, at least 12 characters.

## I can’t log in

- **Forgot the password:** use the link on the login page. No email? Ask another administrator for a new link. Or run `php lou user add NAME --role=admin`: for an existing user it sets a new password, and the role you type.
- **Lost the phone:** use a recovery code, ask an administrator, or run `php lou user 2fa-reset NAME`.
- **Too many wrong passwords:** wait an hour, or run `php lou protection unblock`.

## My change isn’t on the site

1. Is it published? Look at **Review**: it may still wait there.
2. Is the page hidden? Look at **Pages**.
3. Do you see an old copy? Reload with Ctrl+F5. If you use Cloudflare or another cache, empty it.
4. Was the publish finished? The Dashboard says so if one was interrupted, and offers **Continue**.

If files were changed with FTP, click **Rebuild the live site** under **Dashboard → Updates**.

## Form emails don’t arrive

Look under **Forms** first: the messages are safe there. Then open **Settings → Email** and send a test email.

- **The test fails:** check the mail server, port, user name and password with your host.
- **The test works, but emails land in spam:** use a sender address of your own domain.
- **It works again:** `php lou retry` sends the failed ones once more.

## The assistant can’t connect

Is MCP on? It may have reached its time limit. See [It doesn’t connect?](../assistants/connect-an-assistant.md)

## Every page shows a 500 error

Usually the host doesn’t allow one of the rules in `.htaccess`, or it uses an old PHP version. The error log in the hosting panel names the line or the file. Set the domain to PHP 8.3 or newer.

## “No space left on device”

Old backups are the first thing to remove: **Backups → Clean up backups**. If the admin doesn’t open any more, delete a few files from `var/backups/` with FTP, after downloading them.

## Maintenance mode doesn’t end

Click the red button at the top of the admin, or run `php lou maintenance off`.

## Still stuck?

Search or open an [issue on GitHub](https://github.com/Lou-CMS/Lou/issues). Mention the Lou version and what Site health says. Leave out passwords, tokens and your admin’s address. For security problems, see [Keeping it secure](security.md).
