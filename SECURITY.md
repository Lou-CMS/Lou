# Security policy

## Reporting a vulnerability

Please report security problems privately, not in a public issue:
use [Report a vulnerability](https://github.com/Lou-CMS/Lou/security/advisories/new) on the Security tab of this
repository. Only the maintainer sees the report.

Helpful to include: the Lou version (Admin → Updates), what an attacker needs (a visitor, a signed-in editor, an
assistant token, access to the server), the steps to reproduce, and what happens.

Lou is a small side project, so replies can take a few days. Once a fix is released, the advisory is published with
credit to the reporter, unless they prefer otherwise.

## Supported versions

Only the latest release gets security fixes. Installs update from Admin → Updates, and every release zip is signed.

## What is in scope

The Lou code in this repository, the official plugins in `plugins/`, and the release zips. Problems in a site's own
templates or content belong to that site, and problems in PHP, the web server or the host belong to them.
