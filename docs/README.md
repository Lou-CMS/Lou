# Lou documentation

These pages are also on [lou.fodi.be/docs](https://lou.fodi.be/docs/), which is built from this folder. The groups and their order are the menu there, except the last group, which is only on GitHub. Every page in this folder is listed here once.

## Start here

New to Lou? See if it fits, install it and publish a first change.

- [What Lou is, and what it isn’t](start/what-lou-is.md): What it does, what it leaves out, and which kind of site it suits.
- [Install Lou](install.md): Upload a zip, run the web installer, done. No Git, SSH or Composer needed.
- [Your first change](start/first-change.md): Change a sentence, publish it and take it back. About five minutes.
- [Words Lou uses](start/words.md): Draft, Review, entry, theme: what the words in the admin mean.

## Editing a site

For the people who write. No code, and visitors see nothing until you publish.

- [Text and pictures](editing/text-and-pictures.md): Click a text or a picture on the page and change it.
- [Pages and the menu](editing/pages-and-menu.md): Add, copy, hide and delete pages, and arrange the menu.
- [News and other lists](editing/lists.md): News, jobs, team members and other things that come in lists.
- [Review, publish and undo](editing/review-and-publish.md): Check what changed, put it live, and take it back if you need to.
- [Form messages](editing/form-messages.md): Read, download and delete what visitors send through the site.
- [Languages](editing/languages.md): Translate a page, and see what the versions of it share.

## Working with an assistant

Claude, ChatGPT, Copilot or Gemini can do the bigger jobs. A person approves every change.

- [Connect an assistant](assistants/connect-an-assistant.md): Turn the connection on, add one address to your app, and approve it.
- [What an assistant can and can’t do](assistants/what-assistants-can-do.md): What it can change, what it never sees, and how to switch parts off.
- [Asking for changes: examples](assistants/example-requests.md): Requests that work well, and how to get a better result.

## Building a site

Templates and content, for people who know HTML and a little PHP.

- [How a site is put together](building/how-a-site-is-put-together.md): The folders, and how texts and templates become a page.
- [Your first template](building/first-template.md): Build a small site from an empty folder. About fifteen minutes.
- [Make things editable](building/make-things-editable.md): Choose which texts, pictures and lists people can change.
- [Lists and custom fields](building/lists-and-custom-fields.md): News, jobs, team members: describe them once, and get a form for editors.
- [Forms](building/forms.md): Let visitors write to you, and choose where their messages go.
- [Languages and search engines](building/languages-and-search-engines.md): Add a language, and see what search engines and link previews get.
- [Deliver a design](building/deliver-a-design.md): Get a site to its server the first time, and send changes to it later.

## Running a site

For whoever hosts it and keeps it healthy.

- [Hosting and web servers](running/hosting.md): What Lou needs, where the files go, and hosts without PHP.
- [Updates](running/updates.md): Update from the admin, by hand or from the command line.
- [Backups and moving a site](running/backups.md): Make, schedule and restore backups, and take a site to another server.
- [Users and sign-in](running/users-and-sign-in.md): Invite people, choose their role, and ask for a second login step.
- [Keeping it secure](running/security.md): What is safe from the start, and the few things worth switching on.
- [Deploy with Git](deploy-cpanel.md): Optional: keep a site in its own repository and deploy it from cPanel.
- [When something goes wrong](running/troubleshooting.md): Locked out, no emails, an old page that won’t go away.

## Reference

To look things up.

- [Template helpers](reference/template-helpers.md): Everything a template can use, with its arguments.
- [Field types](reference/field-types.md): What a field can hold, how it is stored, and how to print it.
- [Files and settings](reference/files-and-settings.md): Every file of a site, every setting, and what it does.
- [Command line](command-line.md): The commands you can run from a terminal, by what they are for.
- [MCP tools and protocol](mcp.md): Every tool, limit and status code of the assistant connection.
- [Specification](SPEC.md): The full design: content model, templates, builds, forms, the admin and security.

## Working on Lou itself

- [Publishing a release](releasing.md): Signing keys, versions, pre-releases and test builds.
