# Connect an assistant

An assistant such as Claude or ChatGPT can change your site’s layout, design, menus and content. You turn the connection on, give the app one address, and approve it. Its changes wait for you in **Review**.

You need an administrator’s login to turn the connection on. Approving an assistant also works as an editor.

## 1. Turn MCP on

MCP is the way assistants connect. It is off on a new site. Open **Users → AI assistants**, choose how long it should stay on, and click **Turn on**.

![The AI assistants page, with the switch, the time limit and the options](../images/mcp.webp)

A time limit is the safest choice. The connection switches itself off afterwards, and the assistant works again as soon as you turn it back on.

## 2. Add the address to your app

The same page shows your site’s own address, with steps for each app. It looks like this: `https://example.com/_app/mcp.php`

- **Claude, ChatGPT and other chat apps:** add a custom connector with the address. Leave the client ID and secret empty. ChatGPT needs developer mode for this.
- **Microsoft 365 Copilot:** make an agent in Copilot Studio, then **Tools → Add a tool → New tool → Model Context Protocol**. Paste the address and choose **OAuth 2.0 → Dynamic discovery**.
- **Claude Code:** run `claude mcp add --transport http lou https://example.com/_app/mcp.php`, then type `/mcp` and choose **Authenticate**.
- **Gemini CLI:** run `gemini mcp add --transport http lou https://example.com/_app/mcp.php`, then `/mcp auth lou`.
- **GitHub Copilot in VS Code:** copy the settings from the AI assistants page.

## 3. Approve it

The app opens a page of your site. Log in and click **Approve**. The assistant is now listed under **Users → AI assistants**, with the name of the person who approved it.

## 4. Try it

Ask something small first:

> Look at my site and tell me which pages it has.

Then a change:

> Add our new opening hours to the contact page: Tuesday to Sunday, 7:00 to 14:00. Show me a preview.

You get a preview link in the chat. When you like it, ask the assistant to send it to Review, and publish it there.

## Ending the connection

Click **Disconnect** next to the assistant. It also ends when the person who approved it is removed, changes their password or signs out everywhere.

<details><summary>Apps that can’t sign in</summary>

Create a token on the same page and give it to the app. The page has the exact lines to copy. A token is a password for one assistant: make one for each, so you can revoke them one by one.

Some apps take only an address. They can use `https://example.com/_app/mcp.php?key=lou_…`. The address then holds the token, so keep it secret. More in [MCP tools and protocol](../mcp.md).

</details>

## It doesn’t connect?

- **Is MCP on?** While it is off, the address answers like a page that doesn’t exist.
- **Is the address right?** Copy it from the AI assistants page. It is not the admin’s own address.
- **An old chat doesn’t know the tools?** Start a new one after connecting.
- **Dashboard → Site health** lists requests that Lou refused, and why.

## Next

[What an assistant can and can’t do](what-assistants-can-do.md) and [examples of requests](example-requests.md).
