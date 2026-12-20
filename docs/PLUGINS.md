# Writing a ZeeMS plugin

A plugin is a folder in `plugins/` with a `plugin.json`. Administrators enable
it under **Plugins** in the admin, or install it there from a zip file.

```
plugins/hello/
├── plugin.json
├── src/Plugin.php           the main class (optional)
├── views/                   Blade views, as view('hello::name')
├── lang/en/messages.php     translations, as __('hello::messages.key')
├── assets/                  CSS, JS and images, served at /plugins/hello/…
├── database/migrations/     run when the plugin is enabled
└── content-types/*.json     content types it brings, e.g. events (see below)
```

The three plugins that come with ZeeMS are small, complete examples:

| Plugin | Shows |
| --- | --- |
| `site-verification` | settings form, `head()` output |
| `callout` | a block type with its own view, translations and CSS |
| `not-found-log` | migrations, an action hook, admin pages, a menu item, a dashboard card, permissions |

## plugin.json

```json
{
    "name": {"en": "Hello", "sv": "Hej"},
    "version": "1.0.0",
    "description": {"en": "Says hello.", "sv": "Säger hej."},
    "author": "You",
    "homepage": "https://example.com/hello",
    "license": "GPL-3.0-or-later",
    "requires": {"zeems": ">=0.1", "php": ">=8.3", "extensions": ["curl"]},
    "namespace": "Hello\\",
    "class": "Hello\\Plugin",
    "settings": [
        {"key": "greeting", "type": "text", "label": {"en": "Greeting", "sv": "Hälsning"}, "default": "Hello"}
    ]
}
```

- `name` and `version` are required. The **folder name is the slug**: lower
  case letters, digits and hyphens.
- Texts are a string or one string per language.
- `requires` takes `>=`, `<`, `^`, `~`, `1.*`, several constraints separated by
  spaces (all must hold) and `||` (one must hold). A plugin whose requirements
  are not met cannot be enabled.
- `namespace` is autoloaded (PSR-4) from `src/`. A plugin can also ship its own
  `vendor/autoload.php`.
- `settings` builds a settings form in the admin. Types: `text`, `textarea`,
  `url`, `email`, `number`, `checkbox`, `select` (with `options`) and
  `password` (stored encrypted, never shown again).

## The main class

```php
<?php

namespace Hello;

use App\Plugins\PluginApi;

class Plugin extends \App\Plugins\Plugin
{
    public function boot(PluginApi $zee): void
    {
        $zee->head(fn () => '<meta name="greeting" content="'.e($this->setting('greeting')).'">');
    }

    public function activate(): void {}    // once, when enabled (after its migrations)
    public function deactivate(): void {}  // once, when disabled
    public function uninstall(): void {}   // once, when deleted (before its migrations are rolled back)
}
```

`boot()` runs on every request while the plugin is enabled. `$this->setting()`
reads the settings form, `$this->path()` a file in the plugin's folder.

## What `$zee` can do

| Method | Adds |
| --- | --- |
| `block(Block $block)` | a block type in the editor (extend `App\Blocks\Block`; see `app/Blocks/Types`) |
| `head($html)` / `bodyEnd($html)` | HTML at the end of `<head>` / `<body>` on every public page |
| `dashboardCard(fn () => view(…))` | a card on the admin overview |
| `adminRoutes(fn () => …, $permission)` | admin pages at `/admin/plugin/<slug>/…`, named `admin.plugin.<slug>.…` |
| `menu($label, $route, $permission)` | a link in the admin menu |
| `routes(fn () => …)` | public routes; they win over pages with the same address |
| `staticFiles(fn () => ['feed.xml' => …])` | extra files in static builds |
| `on($hook, $callback)` / `filter($hook, $callback)` | code at a hook, see below |
| `asset('style.css')` | the URL of a file in `assets/`, in both modes |
| `mcpTool(Tool $tool)` | a tool for AI assistants on the MCP server, see below |

Output callbacks return a string of HTML, a view or `null`. Strings are
output as they are, so **escape everything with `e()`**.

Admin pages extend the admin layout: `@extends('admin.layout')`.

## Hooks

| Hook | Kind | Arguments |
| --- | --- | --- |
| `head` | output | `['seo' => SeoMeta]` |
| `body_end` | output | `[]` |
| `admin.dashboard` | output | `[]` |
| `front.not_found` | action | `Request` (dynamic mode only) |
| `page.html` | filter | `string $html, Page $page` |
| `entry.html` | filter | `string $html, Entry $entry` (entries of content types) |
| `form.data` | filter | `array $data, Form $form` (a visitor's checked answers, before they are kept and sent) |
| `form.submitted` | action | `FormSubmission $submission, Form $form` (after spam checks; also when answers are not kept) |
| `static.files` | filter | `array $files` (path ⇒ contents) |
| `translation.created` | action | `Page\|Entry $translation, Page\|Entry $source` (a new translation, before anyone has translated it) |

Laravel's own events work too, for example `Page::saved(…)`.

## Languages

On a multilingual site (see [FLERSPRAK.md](FLERSPRAK.md)),
`App\Languages\Languages::current()` is the language of the page being
shown, and `Languages::all()` every language, the main one first. Each is an
`App\Languages\Language` with `code`, `name`, `hreflang()` and
`path('/about')` (`/en/about` in English). In a block, `$context->locale()`
gives the language. A plugin's texts in `lang/<code>/` follow it. Pages and
entries have a `locale`, and `translation('en')` gives one in another
language.

## Tools for AI assistants

A plugin can offer AI assistants its own tools on the [MCP server](MCP.md).
They are named `<plugin>_<name>` (hyphens become underscores), offered only to
users with the permission, and logged like ZeeMS's own:

```php
use App\Mcp\Tool;

$zee->mcpTool(Tool::make('list')
    ->title('Addresses not found')
    ->description('Addresses visitors tried that do not exist.')
    ->input(['days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365]])
    ->permission(Permission::REDIRECTS_MANAGE)
    ->readOnly()
    ->handle(fn (array $args, \App\Mcp\Context $context) => ['addresses' => …]));
```

`input()` takes a JSON Schema for each argument; arguments are checked against
it before `handle()` runs. Return an array (sent as JSON) or a string. Throw
`App\Mcp\ToolError` with a message to tell the assistant what went wrong.
`$context->user` is the token's user. The `not-found-log` plugin has an example.

## Content types

A plugin (or a theme) can bring content types in `content-types/<handle>.json`.
They are created when the plugin is enabled, and follow the file afterwards:

```json
{
    "handle": "event",
    "name": {"en": "Event", "sv": "Evenemang"},
    "name_plural": {"en": "Events", "sv": "Evenemang"},
    "prefix": "events",
    "fields": [
        {"key": "start", "type": "datetime", "label": {"en": "Starts", "sv": "Börjar"}, "required": true, "schema": "startDate"},
        {"key": "kind", "type": "select", "label": "Kind", "options": {"talk": "Talk", "concert": "Concert"}, "segment": "kind"},
        {"key": "place", "type": "entry", "label": "Place", "target": "place", "schema": "location"},
        {"key": "program", "type": "group", "label": "Programme", "schema": "subEvent:Event", "fields": [
            {"key": "time", "type": "datetime", "label": "Time", "schema": "startDate"},
            {"key": "title", "type": "text", "label": "What", "schema": "name"}
        ]}
    ],
    "settings": {"schema_type": "Event", "sort_by": "start", "sort_direction": "asc", "hide_past": true, "feed": false}
}
```

Field types: `text`, `textarea`, `markdown`, `number`, `date`, `datetime`,
`checkbox`, `select` (with `options`), `url`, `email`, `image`, `tags`,
`entry` (with `target`, the handle of a content type, and `multiple`), and
`group` (with `fields`, the fields of each row; plain types only).
`schema` is a schema.org property, optionally with a type: `subEvent:Event`.
`segment` gives each value of a `select` or `tags` field its own page.
On a multilingual site, `"shared": true` makes a field the same in every
language, and `"translatable": false` in `settings` a whole type.
Administrators can change the names and the address, or make the type their
own; a type the site already has with the same handle is never taken over.

## Permissions

Admin routes and menu items take a permission, `plugins.manage` (administrators)
by default. The others are in `app/Auth/Permission.php`: `pages.create`,
`pages.publish`, `redirects.manage`, `analytics.view` and so on. Check them with
`@can('pages.publish')` or `$user->can(…)`, never by role name.

## When something goes wrong

- A plugin that throws while booting is skipped, and the error is shown under
  **Plugins**. A hook callback that throws is skipped too; the rest of the
  page is rendered.
- If a plugin breaks the admin, set `ZEEMS_SAFE_MODE=true` in `.env`: no plugin
  runs, so it can be disabled or deleted. Then remove the line again.
- `ZEEMS_PLUGIN_UPLOADS=false` turns off zip uploads; plugins can then only be
  put on the server by hand.
- Routes from plugins are registered at runtime, so do not use
  `php artisan route:cache`.

## Packaging

`php artisan zeems:package plugins/hello` builds `dist/hello-1.0.0.zip`, and
signs it for the store with `--key` (see [STORE.md](STORE.md)).

A zip made by hand works too: `plugin.json` either at the root of the zip or in
one top folder (`hello/plugin.json` or `hello-1.0.0/plugin.json`). The slug is
`slug` in plugin.json if present, else the folder name without the version.
Uploading a newer version of an installed plugin updates it and runs new
migrations.
