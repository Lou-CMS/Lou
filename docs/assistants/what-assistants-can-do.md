# What an assistant can and can’t do

An assistant works in a draft of its own, like a colleague who isn’t allowed to publish. This page lists what it can reach and what it can’t.

## At a glance

| It can | It can’t |
| --- | --- |
| Read pages, texts, templates and styles | Publish, or undo a publish |
| Change texts, pages, menus and lists | See form messages or newsletter subscribers |
| Change the design: templates, styles, fonts | See or change users, passwords and tokens |
| Upload pictures and files | Change server settings, such as email or security |
| Build a private preview | Add tracking or other custom code |
| Send its changes to Review | Reach anything outside the site’s own files |

## How a job goes

1. The assistant reads how your site is built.
2. It makes the change in its own draft.
3. It builds a preview and gives you the link.
4. It sends the change to **Review**, with a summary.
5. You check it there and publish, or reject it.

![Review with changes waiting from an assistant](../images/review-assistant.webp)

Its name is on everything it does: in Review, in History and in the activity log.

## Is it safe to let it change the design?

A template is a small program that runs when the site is built. Lou therefore checks each one an assistant writes, and refuses anything beyond what a template needs. Still, look at the preview before you publish: Lou checks that a change is allowed, not that it is good.

An assistant can also be misled by text it reads, such as a page it opens on the web. That is another reason why a person publishes.

## Switching parts off

**Users → AI assistants → What assistants may use** has these switches. They apply to every assistant.

- **Make changes:** when off, assistants can only read the site.
- **Read the publish history:** who published what and when.
- **How they connect:** signing in, tokens, tokens in the address, and plain HTTP.

While MCP itself is off, nobody can connect, and the public site doesn’t show that the connection exists.

## What the assistant’s company sees

The assistant sends what it reads from your site to the service it runs on, like anything else you share in that chat. That includes unpublished drafts of its own. It never includes form messages or subscribers, because it can’t read them.

The full list of tools and limits is in [MCP tools and protocol](../mcp.md).
