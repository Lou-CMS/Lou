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

Use **Upload a release** with the older zip, and tick **Allow an older version**.

## Plugins

Plugins have their own versions. **Settings → Plugins** shows which can be updated.

<details><summary>From the command line</summary>

```sh
php lou update --check          # is there a new version?
php lou update                  # install the latest release and rebuild
php lou update --zip=lou-X.Y.Z.zip
```

An install that comes from Git updates through Git instead. The Updates page says so. See [Deploy with Git](../deploy-cpanel.md).

</details>

<details><summary>How Lou checks an update</summary>

Each release lists the SHA-256 hash of every file, and that list is signed with an Ed25519 key. Lou has the public half of the key. It refuses a zip that isn’t signed, is signed with another key, or has a changed, missing or extra file. The check needs PHP’s `sodium` extension, which most hosts have.

An update replaces `src/`, `stubs/`, `vendor-bundled/`, `starters/` and the `lou` command, and nothing else.

</details>
