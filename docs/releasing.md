# Publishing a release

For people who work on Lou itself. To install or update a site, see [Install Lou](install.md) and [Updates](running/updates.md).

## Making a release

1. Once per project, run `php lou release-key`. It writes `src/Setup/release-key.pub` (commit it) and prints a secret key. Add that secret as the repository's Actions secret `LOU_SIGNING_KEY`. Keep no other copy, and never commit it.
2. Add a `## 0.2.0` section to `CHANGELOG.md` and set `App::VERSION` in `src/App.php` to `0.2.0` (a test checks that the changelog has a section for that version).
3. Merge that to main. The **Release** workflow sees that `App::VERSION` changed to a version with no `v0.2.0` tag yet, runs the tests, builds `lou-0.2.0.zip`, signs it, creates the `v0.2.0` tag on that commit and attaches the zip, with a `.sha256` file, to a new GitHub release. Pushes to main that leave the version alone, or set one that is already tagged, do nothing. The release text is the version's `CHANGELOG.md` section (`php lou release-notes --version=0.2.0` prints it), or the list of merged pull requests when there is none.

Pushing a tag by hand still works the same way (`git tag v0.2.0 && git push origin v0.2.0`), for example to release an older commit. The workflow uses only the built-in `GITHUB_TOKEN`; a tag it creates starts no other workflow, which is why the same run builds and publishes.

## Following main

To try changes before they are released, add `'update_channel' => 'main'` to `.env.php`. Admin → Updates and `php lou update` then look at the `latest-main` pre-release instead of the latest release. CI rebuilds it on every push to main (`.github/workflows/main-build.yml`) and signs it with the same release key, so the signature check still applies. Main builds are numbered `<next version>-main.<UTC build time>`, for example `0.2.0-main.20261126101500`, and the newest build time wins, unless the build is of the commit the install already runs. Releases are made from main, so a main install is never offered a release. When a main build is of a released commit, it counts from that release and records it, and Admin → Updates shows it as `0.5.1-main.… same as release 0.5.0`. Every release and main zip records its Git commit (`App::COMMIT` and `commit` in the signed `release.json`). Remove the line to go back to releases: the next release sorts above every main build before it, so it shows up as the update. Like the unsigned switch, this lives in `.env.php` so only someone with FTP or SSH access can turn it on.

## Release candidates

Before a big release, such as 1.0.0, publish candidates first: set `App::VERSION` to `1.0.0-rc.1`, add a `## 1.0.0-rc.1` section to `CHANGELOG.md` and merge, as for any release. The version has a suffix, so the workflow publishes it as a signed GitHub pre-release, and installs on the normal channel are not offered it.

To try candidates on a site, add `'update_channel' => 'candidates'` to its `.env.php`. Admin → Updates and `php lou update` then offer the highest version among the full releases and the candidates, so the site moves from `1.0.0-rc.1` to `1.0.0-rc.2` and, once it is out, to `1.0.0` and the releases after it. Only tags of the exact form `vX.Y.Z-rc.N` count as candidates; a `-beta.1` or the `latest-main` build never does. The line can stay in `.env.php` between candidates: without one, the site simply gets releases.

Before the first candidate of a new major version, check that every official plugin names its plugin interface (`"api"` in `plugin.json`) and has no upper limit on the Lou version that the candidate would be over.

## Major versions

A normal update never moves a site to a new major version, because that one may need changes to the site first. An install on 1.x is offered the newest 1.x release, also after a 2.0 is out, and the Updates page names the new major version with a link to its notes. To move to it, someone uploads its zip under **Upload a release** with **Allow a new major version** ticked, or runs `php lou update --zip=lou-2.0.0.zip --major`. The 0.x versions lead up to 1.0, so they update to 1.x in the normal way.

So a fix for an older major version can still be released after a newer one exists: installs find it in the list of releases, whichever release GitHub marks as the latest.

## Replacing the signing key

`src/Setup/release-key.pub` may hold more than one public key, one per line (a line that starts with `#` is a note). An install accepts a release, the plugin list and a plugin signed with any of them. That is how the key is replaced without locking installs out:

1. Run `php lou release-key --add`. It adds a new public key as a second line and prints the new secret. Commit the file and release as usual, still signed with the old secret.
2. Once installs have that release, change the `LOU_SIGNING_KEY` secret to the new one. Later releases are signed with it. An install that skipped the release from step 1 refuses them, and is updated by uploading that release first.
3. Some releases later, delete the old key's line.

If the old secret may have leaked, do not wait: publish a release that holds only the new key, and tell people to install it by hand (FTP, or an upload with unsigned zips allowed), because an install can't tell a leaked key's signature from a real one.

## Unsigned test builds

An install refuses zips that aren't signed with Lou's release key. To allow them, for example for a zip built locally with `php lou release --unsigned`, add `'allow_unsigned_updates' => true` to `.env.php`. That file is only reachable over FTP or SSH, so a stolen admin login can't turn it on. Uploading such a zip under **Upload a release** then shows a security warning with the zip's SHA-256, and installs only after you type its version. Every file is still checked against the zip's own list. Remove the line to switch it off again.

## Pre-releases

Tag with a suffix, e.g. `git tag v0.2.0-rc.1 && git push origin v0.2.0-rc.1`. The same workflow publishes it as a GitHub *pre-release*. **Check for updates** ignores pre-releases, so only installs where someone uploads that zip under **Admin → Updates → Upload a release** get it. To test a branch without publishing anything, open **Actions → Release → Run workflow**, pick the branch, and download the signed zip from the run's artifacts (kept 14 days; the version defaults to `<current>-dev.<run number>`).

Run `php lou release --version=0.2.0` to build the zip locally into `dist/`. Once the public key is committed, building a release without the matching `LOU_SIGNING_KEY` fails, so you can't publish a zip that installs would refuse.
