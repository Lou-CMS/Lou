# What Lou is, and what it isn’t

Lou is a small CMS for websites that mostly stay the same: company sites, portfolios, small blogs. People change text and pictures right on the page. An AI assistant can change the design. Someone approves the result, and visitors get plain static HTML.

## What makes it different

- **Nothing goes live by accident.** Every change starts in a private draft. You see what changed before you publish it, and you can take a publish back.
- **Visitors get finished pages.** No program and no database runs when someone opens a page. That makes it fast, and leaves little to attack.
- **You bring your own assistant.** Claude, ChatGPT, Copilot or Gemini can connect to the site. They work in a draft of their own and have no way to publish.
- **It runs on ordinary PHP hosting.** Upload a folder and open the installer. There is no database server to set up.

## Good for

- Company sites, portfolios, small organisations and small blogs.
- Sites where one person edits and someone else looks after the design.
- News, jobs, team members and similar lists.
- Sites in several languages.
- Contact forms and newsletter sign-ups.

## Not made for

- Shops, member areas and comments. Lou has no visitor accounts.
- Sites with thousands of entries that change every hour. Each publish builds the pages again.
- Sites that need a plugin for everything. Lou has a handful of official ones.

## Two ways to run it

| | Lou | Lou Desktop (open alpha) |
| --- | --- | --- |
| Where it runs | On your PHP hosting | On your own computer: Windows, macOS or Linux |
| Who can edit | Several people, each with their own login | One person, no login |
| Showing a draft to someone | A private link | Not possible from the app |
| Forms | Lou stores and emails the messages | An outside form service receives them |
| Where the finished site goes | The same server | Any host, also free static ones such as GitHub Pages |

These docs are about Lou on a server, unless a page says otherwise. Editing works the same way in both. More about [Lou Desktop](https://lou.fodi.be/desktop/).

## Next

[Install Lou](../install.md), or see [Hosting and web servers](../running/hosting.md) first to check that your host is suitable.
