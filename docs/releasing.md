# Publishing a release

For people who work on Lou itself. To install or update a site, see [Install Lou](install.md) and [Updates](running/updates.md).

## Making a release

1. Once per project, run `php lou release-key`. It writes `src/Setup/release-key.pub` (commit it) and prints a secret key. Add that secret as the repository's Actions secret `LOU_SIGNING_KEY`. Keep no other copy, and never commit it.
2. Add a `## 0.2.0` section to `CHANGELOG.md` and set `App::VERSION` in `src/App.php` to `0.2.0` (a test checks that the changelog has a section for that version).
3. Merge that to main. The **Release** workflow sees that `App::VERSION` changed to a version with no `v0.2.0` tag yet, runs the tests, builds `lou-0.2.0.zip`, signs it, creates the `v0.2.0` tag on that commit and attaches the zip, with a `.sha256` file, to a new GitHub release. Pushes to main that leave the version alone, or set one that is already tagged, do nothing. The release text is the version's `CHANGELOG.md` section (`php lou release-notes --version=0.2.0` prints it), or the list of merged pull requests when there is none.

Pushing a tag by hand still works the same way (`git tag v0.2.0 && git push origin v0.2.0`), for example to release an older commit. The workflow uses only the built-in `GITHUB_TOKEN`; a tag it creates starts no other workflow, which is why the same run builds and publishes.

## Following main

To try changes before they are released, add `'update_channel' => 'main'` to `.env.php`. Admin → Updates and `php lou update` then look at the `latest-main` pre-release instead of the latest release. CI rebuilds it on every push to main (`.github/workflows/main-build.yml`) and signs it with the same release key, so the signature check still applies. Main builds are numbered `<next version>-main.<UTC build time>`, for example `0.2.0-main.20261126101500`, and the newest build time wins, unless the build is of the commit the install already runs. Releases are made from main, so a main install is never offered a release. When a main build is of a released commit, it counts from that release and records it, and Admin → Updates shows it as `0.5.1-main.… same as release 0.5.0`. Every release and main zip records its Git commit (`App::COMMIT` and `commit` in the signed `release.json`). Remove the line to go back to releases: the next release sorts above every main build before it, so it shows up as the update. Like the unsigned switch, this lives in `.env.php` so only someone with FTP or SSH access can turn it on.

## Unsigned test builds

An install refuses zips that aren't signed with Lou's release key. To allow them, for example for a zip built locally with `php lou release --unsigned`, add `'allow_unsigned_updates' => true` to `.env.php`. That file is only reachable over FTP or SSH, so a stolen admin login can't turn it on. Uploading such a zip under **Upload a release** then shows a security warning with the zip's SHA-256, and installs only after you type its version. Every file is still checked against the zip's own list. Remove the line to switch it off again.

## Pre-releases

Tag with a suffix, e.g. `git tag v0.2.0-rc.1 && git push origin v0.2.0-rc.1`. The same workflow publishes it as a GitHub *pre-release*. **Check for updates** ignores pre-releases, so only installs where someone uploads that zip under **Admin → Updates → Upload a release** get it. To test a branch without publishing anything, open **Actions → Release → Run workflow**, pick the branch, and download the signed zip from the run's artifacts (kept 14 days; the version defaults to `<current>-dev.<run number>`).

Run `php lou release --version=0.2.0` to build the zip locally into `dist/`. Once the public key is committed, building a release without the matching `LOU_SIGNING_KEY` fails, so you can't publish a zip that installs would refuse.
