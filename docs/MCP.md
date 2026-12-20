# The MCP server: let an AI assistant run the site

ZeeMS has a built-in [MCP server](https://modelcontextprotocol.io), so an AI
assistant (Claude, or any other MCP client) can do what the admin can, directly:
write and publish pages, upload images and set their alt text, manage
redirects, read the SEO health and the statistics, build and send the static
site, and manage users, settings, plugins and themes.

## Connecting an assistant

1. Under **My account → AI assistants**, create a personal access token. It is
   shown once, with the commands below filled in.
2. Give it to the assistant:

   - **Claude Code**:
     `claude mcp add --transport http zeems https://example.com/mcp --header "Authorization: Bearer zeems_…"`
   - **Clients configured with JSON** (Claude Desktop, Cursor and others):
     ```json
     {"mcpServers": {"zeems": {"type": "http", "url": "https://example.com/mcp",
       "headers": {"Authorization": "Bearer zeems_…"}}}}
     ```
   - **On the server itself**, over stdio:
     `ZEEMS_MCP_TOKEN=zeems_… php artisan zeems:mcp`

The server speaks Streamable HTTP at `/mcp` (JSON responses, no server-sent
events) and stdio, with protocol versions 2025-06-18, 2025-03-26 and 2024-11-05.

## The same permissions as in the admin

A token belongs to a person, and the assistant has exactly that person's role:

- it is only offered the tools the role may use, and a tool it calls anyway is
  refused (and the refusal logged);
- an author's assistant can only write its own pages and send them for review,
  an analyst's can only read statistics and the SEO health;
- a smaller role takes effect at once, and a revoked or expired token stops
  working at once.

Tokens expire after 30, 90 or 365 days, or never. Only a SHA-256 hash is
stored. Administrators see every token under **AI assistants** and can revoke
any of them.

## Review of published pages

Under **Settings → AI assistants**, *Changes by AI assistants to published
pages need review* is on by default. Then:

- a change an assistant makes to a published (or scheduled) page is saved as a
  **proposal**. The page shows it, field by field, and someone who may
  publish applies or discards it. Pages with proposals are under
  *Waiting for review*;
- a page the assistant wants to publish is sent for review instead;
- an assistant cannot delete a published page.

Turned off, assistants that may publish change published pages directly, as
their person could in the admin. The setting cannot be changed through the
MCP server.

## The log

Every tool call is logged: the person, the token, the tool, its arguments
(passwords, keys and file contents hidden) and the outcome: done, failed, not
allowed or for review. Administrators see it under **AI assistants**, filtered
by person or to changes only; everyone sees their own under **My account**.
The log keeps 90 days (`model:prune` in the scheduler).

## Tools

| Area | Tools | Permission |
| --- | --- | --- |
| Pages | `list_pages`, `get_page`, `create_page`, `update_page`, `delete_page`, `list_block_types` | `pages.create` (and the page policy) |
| Content types | `list_content_types`, `list_entries`, `get_entry`, `create_entry`, `update_entry`, `delete_entry` | `pages.create` (and the entry policy) |
| Languages | `list_languages`, `create_translation`, `mark_translation_up_to_date` | everyone, `pages.create` |
| Media | `list_media`, `upload_media` (https:// URL or base64), `update_media` (alt text), `delete_media` | `media.upload` |
| Redirects | `list_redirects`, `create_redirect`, `delete_redirect` | `redirects.manage` |
| Forms | `list_forms`, `get_form`, `save_form`, `list_form_submissions` | `forms.manage` |
| SEO | `seo_report` | everyone |
| Publishing | `site_status`, `build_site`, `deploy_site` | `site.publish` |
| Statistics | `analytics_report` (7, 28 or 90 days), `analytics_realtime`, `search_console_report` (Google Search, also for one page) | `analytics.view` |
| Settings | `get_settings`, `update_settings` | `settings.manage` |
| Users | `list_users`, `create_user`, `update_user`, `delete_user` | `users.manage` |
| Plugins and themes | `list_plugins`, `enable_plugin`, `disable_plugin`, `list_themes`, `activate_theme`, `get_theme_settings`, `update_theme_settings` | `plugins.manage`, `themes.manage` |
| Store | `search_store`, `list_updates`, `request_from_store` | `plugins.manage` or `themes.manage` |

Pages are written with the same rules as the editor: the same validation, the
same cleaning of blocks, the same redirects when an address changes.
`create_page` and `update_page` take blocks, or Markdown for a single text
block. Arguments are checked against each tool's JSON Schema, and unknown
arguments are refused, so a typo is not silently ignored.

On a site with several languages, `list_pages` and `list_entries` take a
`locale`, `create_page` and `create_entry` create in a language, and
`get_page` and `get_entry` list a page's `translations`. `get_page` finds a
page by its path in any language (`/en/about-us`). `create_translation` makes
a page or entry in another language, linked to its source: the assistant
gives the translated title, blocks and SEO fields, and the rest is copied.
Translations follow the same review rules as everything else. A
translation whose source has changed since is `outdated`, and `get_page` and
`get_entry` show its `source_changes`; after translating them,
`mark_translation_up_to_date` clears the mark. `list_languages` gives each
language's domain, if it has one of its own, and its writing direction. `update_media` takes a
`locale` for alt text in another language.

Some things are left to people on purpose:

- **Passwords**: `create_user` makes no password; an administrator sets one.
- **Secrets**: GA4 keys and deploy passwords cannot be read or set.
- **Installing code**: `request_from_store` only *suggests* a plugin or theme,
  with a reason. It appears under **Store**, where an administrator installs
  it, or dismisses it.

## Resources and prompts

Resources give the assistant context before it changes anything:
`zeems://site` (the site, and the user's role and permissions),
`zeems://languages`, `zeems://blocks` (block types), `zeems://content-types`, `zeems://pages/{id}`, `zeems://theme` and
`zeems://theme/templates/{name}`, and `zeems://analytics/overview`.

Prompts are ready-made tasks a client can offer: `write_page`,
`translate_page`, `missing_translations`, `improve_meta_descriptions`,
`improve_search_results` (better titles and descriptions for the pages
Search Console shows as opportunities) and `summarize_traffic`.

## Tools from plugins

A plugin adds tools with `$zee->mcpTool()`, see [PLUGINS.md](PLUGINS.md).

## Settings

| `.env` | |
| --- | --- |
| `ZEEMS_MCP=false` | turns the MCP server off |
| `ZEEMS_MCP_PER_MINUTE=120` | requests per minute and token |

Requests with an `Origin` header from another site are refused, as the MCP
specification asks, to protect against DNS rebinding.
