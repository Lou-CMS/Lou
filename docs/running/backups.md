# Backups and moving a site

A backup is one zip file with everything that makes up the site. Lou makes one by itself before every publish and every restore. Those stay on the same server, so keep a copy somewhere else too.

## Make a backup

**Backups → Create backup**, choose what goes in, and click **Start backup now**. Download it from the list afterwards.

![The list of backups in the admin](../images/backups.webp)

| Part | What it holds |
| --- | --- |
| Content | Pages, texts, menu, redirects |
| Media | Pictures and files added in the editor |
| Design | Templates, styles and design pictures |
| Database | Form messages, subscribers, activity log |
| History | Old versions of everything. Left out unless you tick it |
| Themes | Stored themes, if there are any |

Passwords and API keys are not in it. User accounts aren’t either.

## Backups on a schedule

Switch on **Scheduled backups** under **Settings → Plugins**. It makes a backup daily or weekly and can send a copy to another server or a storage service: SFTP, FTPS, S3, WebDAV, Dropbox or Google Drive. Copies hold what visitors sent through forms, so encrypt them with a password.

Lou needs a cron job for exact times. The page shows the line to copy.

## Restore a backup

1. **Backups → Restore a backup**, and choose the file.
2. Untick the parts you want to keep as they are now.
3. Check the result on **Review** and publish it.

Pages, pictures and design wait on Review first. Form messages, history and stored themes are replaced at once. Lou backs up the current state before it changes anything.

To take back a single publish, [History](../editing/review-and-publish.md) is quicker.

## Move a site to another server

1. Make a backup on the old server and download it.
2. [Install Lou](../install.md) on the new one. In the installer, choose **Start from → Upload a site** and pick the backup.
3. Set up email and invite the users again. Passwords and accounts don’t move.
4. Check the site, then point the domain at the new server.

A site made with **Lou Desktop** moves the same way: choose its `.lou` file.

## Delete old backups

**Backups → Clean up backups** deletes all but the newest few, or everything before a date. You see the list before anything goes.

<details><summary>From the command line</summary>

```sh
php lou backup                              # into var/backups/
php lou backup --exclude=media --keep=14    # smaller, keep the newest 14
php lou backup --password=…                 # encrypted, and with the keys in .env.php
php lou restore FILE                        # replaces the live site right away
php lou backup cleanup --keep=10            # lists what would go; add --yes to delete
```

A nightly backup with cron:

```sh
30 3 * * * php ~/lou/lou backup --keep=14 >/dev/null
```

</details>

<details><summary>“The backup is too large when unpacked”</summary>

Lou refuses zips that look like a zip bomb: more than 100,000 files, or more than 512 MB unpacked and also more than 20 times the size of the zip. If you trust the file, raise the limits in `.env.php`:

```php
'restore_limits' => ['unpacked_mb' => 2048, 'ratio' => 50, 'files' => 200000],
```

</details>
