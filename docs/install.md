# Install Lou

You upload one folder and fill in one form. It takes about ten minutes. Git, SSH and Composer are not needed.

You need hosting with PHP 8.3 or newer (8.3 to 8.6 are tested) and a way to upload files: FTP, or the file manager of the hosting panel. Not sure about your host? See [Hosting and web servers](running/hosting.md).

> No hosting yet, or just one person editing? [Lou Desktop](https://lou.fodi.be/desktop/) runs on your own computer. It is in open alpha. This page is about Lou on a server.

## 1. Download

Get `lou-<version>.zip` from the [releases page](https://github.com/Lou-CMS/Lou/releases) and unpack it. You get one folder, `lou`.

## 2. Upload

Which way fits depends on one thing: can you choose the folder your domain points to?

**Yes, any folder.** This is the best option. It works for subdomains and extra domains on most hosts.

1. Upload the `lou` folder to your home folder, **not** inside `public_html`.
2. Point the domain at `lou/public`. Hosting panels call this the document root.
3. Open `https://your-domain/`. The installer appears.

**No, it is always `public_html`.** That is so for the main domain on cPanel.

1. Upload the `lou` folder to your home folder, next to `public_html`.
2. Copy `lou/public/install.php` into `public_html`.
3. Open `https://your-domain/install.php`.

<details><summary>What happens to files that are already in public_html</summary>

Lou builds the site straight into `public_html`. It only replaces the files and folders it wrote there itself. Everything else stays, such as `cgi-bin`, `.well-known` and the folders of other domains.

If an old file is in the way, a default `index.html` for example, Lou moves it to `lou/var/replaced/`. The PHP version lines that cPanel writes into `.htaccess` are kept.

Lou refuses to run with its own folder inside the web root. Its code, database and backups could then be downloaded.

</details>

## 3. Fill in the installer

The installer first checks the server. If something says FAIL, fix it in the hosting panel and reload the page. On cPanel, **MultiPHP Manager** sets the PHP version and **Select PHP Version → Extensions** the extensions.

Then it asks for:

- **Setup key.** This proves that the site is yours. Open `lou/var/install-key.txt` with FTP or the file manager and copy the key.
- **Site address**, such as `https://www.example.com`.
- **Start from.** Choose **Company site**, **Blog**, or **Upload a site** to continue with one you already have.
- **Your admin account.**
- **Email.** Leave it for later if you like. Without it, emails from forms go to a log file only.

Click **Install**. Lou builds the site and switches the installer off.

<details><summary>What you can upload as a site</summary>

- A Lou backup, which moves a site together with its form messages. See [Backups and moving a site](running/backups.md).
- A Lou Desktop site (a `.lou` file).
- Any zip with a `site/` folder in it, for example a client site repository from GitHub (**Code → Download ZIP**).

</details>

## 4. Save the admin’s address

The last page shows the address of your admin. It is a secret one, such as `https://your-domain/_app/k3jx9q2mzt7v4pw8ra1c`, so that strangers don’t find the login page. **Bookmark it.**

Lost it? See [When something goes wrong](running/troubleshooting.md).

## 5. Finish the setup

- **Email:** enter your mail server under **Settings → Email** and send a test.
- **People:** invite the others who edit the site. See [Users and sign-in](running/users-and-sign-in.md).
- **Backups:** set up regular ones, with a copy somewhere else. See [Backups and moving a site](running/backups.md).
- **Assistant:** optional. See [Connect an assistant](assistants/connect-an-assistant.md).

<details><summary>Cron jobs</summary>

If your host has cron jobs, add these two. The first tries failed form emails and newsletter sign-ups again every hour. The second makes a backup every night and keeps the newest 14. You don’t need it if you use the Scheduled backups plugin. Some hosts need the full path to PHP.

```sh
0 * * * *  php ~/lou/lou retry >/dev/null
30 3 * * * php ~/lou/lou backup --keep=14 >/dev/null
```

API keys go in `lou/.env.php`. Copy `.env.example.php` to start.

</details>

## Next

[Your first change](start/first-change.md) shows how to edit, publish and undo.
