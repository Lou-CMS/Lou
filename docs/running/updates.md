# Updates

An update replaces Lou itself. Your texts, pictures, design, messages and settings stay as they are, and the site keeps running.

## Update from the admin

Lou looks for a new version once a day, while an administrator has the admin open. If there is one, **Dashboard → Updates** shows a badge.

1. Make a backup under **Backups**. Lou doesn’t make one before an update.
2. Open **Dashboard → Updates**. It shows what is new.
3. Click **Update to …**.
4. When Lou asks, rebuild the live site.

Security fixes are marked in the list of changes. Install those soon.

## Get an email about new versions

Enter an address under **Update emails** on the Updates page. Lou sends one email per new version, with what changed. The subject says so if there is a security fix.

With an address set, Lou also looks for updates after form messages and assistants’ requests, not only while the admin is open.

<details><summary>For a site that hardly anyone opens</summary>

Add a daily cron job. It is also needed on servers that can’t send a page first and check afterwards, which means anything but PHP-FPM and LiteSpeed.

```
0 7 * * * php ~/lou/lou update --notify >/dev/null
```

A site that is updated through Git, or that follows the main branch, gets no emails.

</details>

## If the server can’t reach GitHub

Download the zip from the [releases page](https://github.com/Lou-CMS/Lou/releases) and choose it under **Upload a release** on the same page.

You can also unpack it over the old files with FTP. The zip never contains your site or its settings. The admin then asks you to rebuild.

## Going back to an older version

If something stops working after an update, open **Go back to Lou X.Y.Z** on the Updates page and press the button. Then rebuild, as after an update. Your content, settings and form messages stay as they are now.

Lou keeps one version: the one that ran before the last update. For any other, use **Upload a release** with the older zip, and tick **Allow an older version**.

Newer versions also fix security problems, so update again once the problem is solved.

<details><summary>If the admin doesn’t open any more</summary>

Run this in the install folder. It uses the kept copy, so it works even when the new version doesn’t start:

```sh
php var/previous/lou update --back --root=.
```

Without a command line, use FTP or the host’s file manager: copy `src`, `stubs`, `vendor-bundled`, `starters` and `lou` from `var/previous/` over the ones in the install folder.

</details>

<details><summary>What goes back</summary>

Only Lou’s code, from `var/previous/` (under 10 MB). Lou checks every file of the copy first. An official plugin goes back too if its newer version doesn’t run on the older Lou. If your design already uses something only the newer Lou has, the rebuild says so and the site stays as it was.

An update by FTP or Git keeps no copy.

</details>

## A new major version

The first number of a version changes when a site may need changes too, such as from 1.9 to 2.0. Lou never makes that step by itself: the Updates page names the new version and links to its notes, and goes on offering updates for the one you have.

To move to it, read the notes, make a backup, and choose its zip under **Upload a release** with **Allow a new major version** ticked. The step from 0.x to 1.0 is an update like any other.

<details><summary>What stays the same from 1.0 on</summary>

A site made for one 1.x version works on every later 1.x version: its files, its templates, its addresses, its backups and the assistants’ tools. Lou’s own code and the look of the admin can change at any time, and so can the way plugins are written. The full list is in section 14 of the [specification](../SPEC.md).

</details>

## Plugins

Plugins have their own versions. **Settings → Plugins** shows which can be updated.

<details><summary>From the command line</summary>

```sh
php lou update --check          # is there a new version?
php lou update                  # install the latest release and rebuild
php lou update --zip=lou-X.Y.Z.zip
php lou update --zip=lou-2.0.0.zip --major   # also move to a new major version
php lou update --back           # go back to the version before the last update
```

An install that comes from Git updates through Git instead. The Updates page says so. See [Deploy with Git](../deploy-cpanel.md).

</details>

<details><summary>Trying a version before it is released</summary>

Before a big release there are candidates, such as `1.0.0-rc.1`. To get them on a test site, add this line to `.env.php`:

```php
'update_channel' => 'candidates',
```

The site is then offered candidates as well as releases, and moves on to the final version when it is out. The line can stay.

</details>

<details><summary>How Lou checks an update</summary>

Each release lists the SHA-256 hash of every file, and that list is signed with an Ed25519 key. Lou has the public half of the key. It refuses a zip that isn’t signed, is signed with another key, or has a changed, missing or extra file. The check needs PHP’s `sodium` extension, which most hosts have.

An update replaces `src/`, `stubs/`, `vendor-bundled/`, `starters/` and the `lou` command, and nothing else.

</details>
