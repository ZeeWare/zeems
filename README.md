# ZeeMS

ZeeMS is an open-source CMS built on Laravel, with first-class **SEO** and
**Google Analytics 4** integration. One codebase serves a site either
**dynamically** (rendered on each request) or **statically** (rendered to plain
HTML on publish).

> Status: early development. See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
> for the plan and [docs/ROADMAP.md](docs/ROADMAP.md) for what comes next
> (both in Swedish).

## What works today

- **Installer** in the browser or the terminal (English and Swedish)
- **Pages** built with a visual block editor, with drafts, scheduling, a home
  page and a live preview
- **SEO**: titles, meta descriptions, canonical URLs, noindex, Open Graph and
  Twitter cards, JSON-LD (WebSite, WebPage, BreadcrumbList), `sitemap.xml`,
  `robots.txt`, a Google result preview in the editor, automatic 301 redirects
  when an address changes, a redirect manager and an SEO health panel
- **Google Analytics 4** with Consent Mode v2 and a built-in cookie banner,
  and **statistics in the admin** from the GA4 Data API (see below)
- **Content types** besides pages, such as news, events, products or a team,
  each with its own fields, address, list and search engine data (see below)
- **Multilingual sites**: every page and entry in several languages, with
  its own address (`/en/about-us`), `hreflang`, a sitemap with every
  language, a language switcher and translation in one click (see below)
- **Themes** in `themes/`, with the `zee-starter` theme included: installed
  from a zip, previewed on your own site and then activated, with **colors,
  fonts and a logo** chosen in the admin and a live preview (see below)
- **A plugin and theme store** in the admin: search, install with one click,
  and updates with automatic rollback, from a registry of signed releases
  (see below)
- **Static mode**: the whole site rendered to plain HTML files that can be
  hosted anywhere, rebuilt automatically when content changes (only what
  the change affects) and **sent to
  FTP/FTPS, SFTP, Amazon S3 (or R2, B2, Spaces, MinIO), Netlify, Cloudflare
  Pages or a Git branch (GitHub Pages, GitLab Pages …)**
- **Plugins**: block types, `<head>` tags, admin pages, settings forms,
  migrations and hooks; installed from a zip in the admin (see below)
- **Roles**: administrators, editors, authors and analysts, with a review
  queue for pages written by authors (see below)
- **Media library**: drag-and-drop uploads, a picker in the page editor, alt
  text managed in one place, and responsive images (see below)

- **Updates of ZeeMS itself** from the admin with one click: signed
  releases, maintenance mode, migrations, a check that the site answers and
  automatic rollback, and optional automatic bug fix releases (see
  [docs/UPDATES.md](docs/UPDATES.md))
- **Forms** that work in static mode too: built in the admin, shown with a
  block, answers kept, e-mailed and sent to a webhook, spam stopped without
  CAPTCHAs (see below)
- **A headless API**: the published content as JSON for a front end in
  Nuxt, Next, Astro or an app, with SEO data, a router, an OpenAPI
  description and webhooks when content changes (see below)
- **An MCP server** so an AI assistant (Claude, or another MCP client) can do
  what the admin can, with the role of the person whose token it uses, review
  of changes to published pages, and a log of everything it does (see below)

Coming next: see [docs/ROADMAP.md](docs/ROADMAP.md).

## Blocks

Pages are made of blocks: text (Markdown), heading, image, button, quote, FAQ,
video, divider and HTML. Add them from the menu, reorder them by dragging or
with the arrow buttons, and see the page in the active theme, on desktop or
mobile, before saving.

Blocks do some SEO and privacy work for you:

- Headings are H2–H4 (the page title is the H1) and get an `id`, so sections
  can be linked to.
- Image blocks use the media library's responsive images and alt text, with
  an optional caption and a wide size.
- FAQ blocks render as `<details>` and add `FAQPage` structured data.
- Video blocks (YouTube via youtube-nocookie.com, Vimeo with `dnt=1`) load
  nothing from the provider until the visitor presses play.
- Button clicks are sent to GA4 as a `cta_click` event.

Blocks are stored as JSON in `pages.blocks`. Each block type is a class in
`app/Blocks/Types` that lists its fields; the editor is built from those
fields, and the server checks and cleans what it receives. Links must be
paths, `https://`, `mailto:` or `tel:`.

## Content types

Under **Content types**, administrators create kinds of content besides pages:
news, events, products, team members, case studies (five templates to start
from) or anything else. Each has:

- **its own fields**: text, long text, Markdown, number, date, date and time,
  yes/no, choice, link, email, image, tags, links to entries of another
  type (one or several: an event's place, a post's authors), and repeating
  groups of fields (an event's programme, as rows of time and title),
  required or not.
  Values are stored as JSON, so adding a type or a field needs no database
  change;
- **categories and tags with their own pages**: a choice or tags field can
  give each value a page, `/news/category/press`, linked from the archive as
  filters that work in static mode too;
- **an RSS feed** at `/news/feed.xml`, if wanted;
- **its own address**: `/events` lists the entries, sorted and split into
  pages (`/events/page/2`), and `/events/spring-concert` is one entry. Past
  events can be hidden automatically;
- **its own menu item** in the admin, with the same editor, roles, review,
  SEO fields and Google preview as pages, and the block editor if wanted;
- **schema.org data from its fields**: the type is an `Event`, `Product`,
  `BlogPosting`, `Person` …, and each field can be mapped to a property such
  as `startDate`, `location` or `price` (prices become an `Offer`);
- a place in `sitemap.xml`, static builds, redirects when an address changes,
  and the MCP server (`create_entry` and friends).

The **List of content** block shows the latest or next entries of a type on
any page. Themes use `entry.blade.php` and `archive.blade.php` (or
`entry-<handle>` and `archive-<handle>` for one type), with
`$entry->field('start')`, `$entry->display('start')` and `$entry->fieldList()`.
`$entry->related('place')` gives linked entries and `$entry->linkedFrom()` the
entries that link here.

Under **Content types**, types and their entries can be **exported and
imported** as JSON, to move them to another site (`zeems:content:export` and
`zeems:content:import` in the terminal). Links between entries are kept;
media files are not included.

Plugins and themes can bring content types in `content-types/<handle>.json`
(the same fields as in the admin; see `App\Content\CodeTypes`). They appear
when the plugin is enabled or the theme activated, follow the file, and can
be made the site's own in the admin. AI changes to published entries become
proposals, as for pages. See [docs/INNEHALLSTYPER.md](docs/INNEHALLSTYPER.md)
for the plan (in Swedish).

## Languages

A site starts with one language, the one chosen when installing. Under
**Languages**, administrators add more. Each has a name, a region for search
engines (`en-GB`) and an address prefix:

- **the main language has no prefix** (`/om-oss`), the others have theirs
  (`/en/about-us`, and `/en` for the home page). Nothing changes for a site
  with one language: no prefixes, no `hreflang`, the same HTML as before;
- **a new language is unpublished** until it is published, so it can be
  translated in peace: only signed-in staff see it;
- **every page and entry is translated on its own**, with its own title,
  address, blocks, SEO fields, status and review. The lists in the admin
  show one language at a time, with a column for each of the others, and
  **Translate** makes a draft copy in that language, linked to its source;
- **content types get an address and names per language** (`/evenemang`
  and `/en/events`), and the site its name and tagline per language;
- **search engines get** `hreflang` links between the translations (with
  `x-default` for the main language), `og:locale` and `og:locale:alternate`,
  `inLanguage`, and a `sitemap.xml` with every language's addresses and
  their alternates. A page that is not translated has no address in that
  language: the switcher links to the language's home page instead;
- **themes get** `$languages` (every language, linking to this page in it),
  `$translations` and `$site['home']`; `zee-starter` has a language switcher
  that any theme can include with `@include('theme::partials.language-switcher')`.
  Archives, feeds, the menu, links between entries and the List of content
  block show the language being shown. A theme can bring its own texts in
  `lang/<code>/` and use them as `__('theme::file.key')`;
- **static builds** write every published language, the main one at the root
  and the others in their folder (`/en/about-us/index.html`);
- changing a prefix or the main language **adds redirects** from the old
  addresses.

Working with translations:

- **out-of-date translations** are marked in the lists and the editor when
  their source has changed since, with what changed (the title, SEO fields,
  fields and blocks, before and after), until someone marks them as up to
  date;
- **fields can be the same in every language** (a date, a price, an image):
  filled in in the main language, copied to the translations and locked
  there. **A whole content type can be the same in every language** (a team,
  say): its entries are written once and shown under every language's
  address, with the main language's as canonical;
- **field labels, choices and the addresses of category and tag pages** are
  translated per language (`/en/news/category/press`);
- **alt text per language** in the media library;
- **users can be limited to some languages**, for translators: they read the
  others but change only theirs;
- **statistics per language**: page views per language, and every report
  for one language's pages;
- the languages can be **ordered** (the switcher's order), and **the main
  language can have a prefix too** (`/sv/om-oss`): then `/` sends visitors
  to their language by their browser's setting, or in static mode lets them
  choose.

For larger sites:

- **a language can have its own domain** (`https://example.de`): it lives
  there without a prefix, links between the domains are full addresses, and
  each domain has its own sitemap. In static mode it gets a site of its own,
  built next to the main one and sent to its own folder, bucket, Netlify
  site, Cloudflare Pages project or Git repository with the main target's
  sign-in;
- **XLIFF for translation agencies**: under Pages → Translation agency, the
  main language's texts (all, or what is missing or out of date) download as
  XLIFF 1.2, with existing translations as suggestions. The translated file
  is read back in: missing translations become drafts, and translations
  whose source has not changed since are marked up to date;
- **a banner suggests the visitor's language**, from the browser's settings,
  without redirecting: `<x-zeems.language-suggestion :languages="$languages" />`
  in themes (`zee-starter` has it). It can be turned off;
- **right-to-left languages** (Arabic, Hebrew, Persian …) get `dir="rtl"`,
  and `zee-starter` uses logical CSS, so it mirrors.

The admin's own language is chosen per user under **My account**. AI
assistants can list the languages, translate with `create_translation`, see
what changed in a translation's source and mark it as up to date (see
below). See [docs/FLERSPRAK.md](docs/FLERSPRAK.md) for the plan (in
Swedish).

## Statistics

The admin shows your Google Analytics 4 numbers: users, sessions, views,
engagement and key events compared with the period before, users per day,
top pages (linked to their editor), traffic channels, devices, countries,
button clicks, events, and visitors right now.

ZeeMS reads them with the GA4 Data API and a service account that can only
read, so no Google SDK or OAuth app is needed:

1. In the Google Cloud console, enable the **Google Analytics Data API** and
   create a service account with a JSON key.
2. In Google Analytics, add the service account's email under
   **Admin → Property access management** with the **Viewer** role.
3. In ZeeMS, paste the property ID and the JSON key under
   **Settings → Statistics in the admin**.

The key is stored encrypted with `APP_KEY` and never shown again. Reports are
cached for 15 minutes, and errors from Google are explained in plain words
(missing access, API not enabled, wrong property ID). The server needs to
reach `oauth2.googleapis.com` and `analyticsdata.googleapis.com`.

### Google Search Console

With a Search Console property as well, the statistics show how the site
does in Google's results: clicks, impressions, click rate and average
position compared with the period before, clicks per day, the top searches,
the top pages (linked to their editor), and **opportunities**: searches
where a page is shown often but lands in position 4–20, where a better title
and description, or more about the subject, can move it up. The editor shows
each published page's last 28 days in Google and the searches behind them.
With several languages, the statistics show one language at a time.

It uses the same service account:

1. In Google Cloud, enable the **Google Search Console API**.
2. In Search Console, add the service account's email under **Settings →
   Users and permissions** (Restricted is enough).
3. In ZeeMS, enter the property under **Settings → Google Search Console**:
   `sc-domain:example.com` or `https://example.com/`, as Search Console
   shows it.

Search Console's numbers are two to three days behind, so its periods end
three days ago. They are cached for an hour. The server needs to reach
`searchconsole.googleapis.com` too. Search Console alone, without GA4, is
enough for the statistics page.

## Users and roles

Administrators add people under **Users** and choose their role. Leave the
password empty and ZeeMS makes one that is shown once, to hand over.

| Role | Can |
| --- | --- |
| Administrator | everything: users, settings, content types, plugins, themes, the store, AI tokens and their log, the statistics connection, where the site is sent |
| Editor | all content: write, review and publish every page, media, redirects, forms and their answers, build and send the site |
| Author | write their own pages and send them for review, upload images |
| Analyst | see the overview and the statistics |

- **Review**: authors choose *Waiting for review* instead of *Published*.
  Editors see a notice on the overview and a *Waiting for review* tab under
  Pages. Once a page is published, only editors change it, so nothing goes live
  without review.
- There is always at least one administrator, and no one can remove themselves.
- Everyone changes their own name, email and password under **My account**.
  A new password signs out every other browser.
- Permissions are Laravel gates (`pages.publish`, `users.manage`, …), so
  themes and plugins check `@can('pages.publish')`, never role names.

## Plugins

Plugins live in `plugins/<slug>/` and are managed under **Plugins** in the
admin (administrators only): enable, disable, settings, delete, and install or
update from a zip file. Three come with ZeeMS:

- **Site verification**: Google Search Console, Bing, Yandex, Pinterest and
  Meta verification tags
- **Callout block**: tips, notes and warnings in the block editor
- **404 log**: addresses visitors tried that do not exist, turned into
  redirects with one click, and a card on the overview

A plugin that fails is skipped and its error shown in the admin, so it never
takes the site down; `ZEEMS_SAFE_MODE=true` runs no plugins at all. See
[docs/PLUGINS.md](docs/PLUGINS.md) to write one.

## The store

Under **Store**, administrators search plugins and themes by name and
category, read what they do and what changed, and install them with one
click. What does not run on the server's ZeeMS or PHP version is shown, with
the reason, but cannot be installed.

- Every release is a zip with a SHA-256 checksum and an Ed25519 signature;
  ZeeMS installs only what matches the registry's public key.
- The registry is checked every night. The menu shows how many updates there
  are, and **Updates** lists what changed. Update one at a time or all at
  once; if an update fails to install, migrate or load, the previous version
  is put back.
- The registry's address can be changed, so a company can run its own.
- `php artisan zeems:package` builds and signs a plugin or theme for a
  registry, and `zeems:updates` checks for and installs updates.

Set it up with `ZEEMS_STORE_REGISTRY` and `ZEEMS_STORE_PUBLIC_KEYS`; see
[docs/STORE.md](docs/STORE.md).

## AI assistants (MCP)

ZeeMS has a built-in MCP server, at `/mcp` and as `php artisan zeems:mcp`.
Everyone creates a personal access token under **My account**, where the
commands to connect Claude Code, Claude Desktop and other clients are shown.

- The assistant has the role of the person whose token it uses: an author's
  can write and send pages for review, an analyst's can only read.
- Tools for pages and blocks, translations, media and alt texts, redirects,
  SEO health, statistics, building and sending the static site, users,
  settings, plugins, themes and the store; resources (the site, its
  languages, block types, pages, the theme's templates) and prompts ("write a
  page about …", "translate this page", "improve the meta descriptions",
  "summarize the traffic").
- Changes to published pages are saved as proposals that someone who may
  publish applies (on by default, under **Settings**).
- Every call is logged with its token, under **AI assistants**.
- Assistants can suggest plugins and themes from the store; an administrator
  installs them.
- Plugins can add their own tools.

See [docs/MCP.md](docs/MCP.md).

## Forms

Make forms under **Forms**: contact forms, sign-ups, bookings. Each has
fields (text, e-mail, phone, web address, number, date, longer text, a
drop-down, radio buttons, checkboxes, a consent box), a button text, a
thank-you message or page, and where answers go. Put one on a page with the
**Form** block.

- **Works without JavaScript, and on static sites.** The block is a plain
  HTML form that posts to ZeeMS at `/zeems/forms/<handle>`. On a static site
  that is ZeeMS at its own address (Settings → *Address forms are sent to*),
  since the static host runs no code. Without JavaScript the visitor comes
  back to the page, where `#…-sent` shows the thank-you text with CSS alone;
  with it, a small inline script sends the form in the background and shows
  what to fix next to each field.
- **Answers** are kept in the admin (with a count of new ones in the menu),
  e-mailed to the addresses you choose (replies go to the visitor) and sent
  as JSON to a webhook (Zapier, Make, n8n, a CRM). Download them as CSV.
  Choose how many days to keep them, for GDPR; or keep none at all.
- **Spam**: a field people never see, a minimum time to fill in the form and
  a limit per visitor (`ZEEMS_FORMS_PER_MINUTE`, 10). Spam gets the same
  answer as a real visitor, so bots learn nothing. No CAPTCHA, no cookies.
- **Other sites cannot post** to your forms: browsers must come from the
  site's own addresses (the site, the static site, the languages' domains,
  the headless front end).
- **GA4**: a sent form is reported as `generate_lead`.
- Or send a form to another service (Formspree, Netlify Forms) instead.
- Plugins get `form.data` and `form.submitted`; AI assistants get
  `list_forms`, `get_form`, `save_form` and `list_form_submissions`.

E-mail needs `MAIL_*` in `.env`; until then notifications go to the log and
the admin says so. More in [docs/FORMULAR.md](docs/FORMULAR.md) (Swedish).

## Headless API

Turn it on under **Headless API**: the site's published content as JSON at
`/api/v1`, for a front end in Nuxt, Next, Astro, SvelteKit or an app.

| | |
| --- | --- |
| `GET /api/v1/site` | name, tagline, languages, logo, SEO for the home page |
| `GET /api/v1/navigation` | the menu, as the theme shows it |
| `GET /api/v1/pages`, `/pages/{id}` | pages, with blocks, HTML, SEO and translations |
| `GET /api/v1/content-types`, `/content/{type}`, `/content/{type}/{id or slug}` | entries, in the type's order, with `filter[field]=value` |
| `GET /api/v1/route?path=/en/about` | what is at an address: a page, an entry, an archive or a redirect |
| `GET /api/v1/search?q=` | pages and entries |
| `GET /api/v1/media`, `/forms/{handle}`, `POST /forms/{handle}` | files, and forms to draw and send |
| `GET /api/v1/openapi.json` | an OpenAPI 3.1 description, with each content type's fields |

- `?lang=en` for another language; `?page=`, `?per_page=` for lists.
- **SEO comes along**: title, description, canonical, hreflang, Open Graph
  and the same JSON-LD the themes print, so a headless site loses nothing.
- **Public or with a key**: published content is public anyway, so keys are
  optional. API keys (`zapi_…`) only read published content. A personal
  access token of an editor with `?preview=1` shows drafts, for previews.
- **The front end's address**: links, canonical URLs and hreflang point at
  it; images and files still point at ZeeMS.
- **CORS** for any site or the ones you list; **ETags**, so unchanged
  content costs a `304`.
- **Webhooks** when content changes, for a rebuild at Netlify, Vercel or
  Cloudflare Pages, signed with HMAC-SHA256 (`X-ZeeMS-Signature`).

Read-only by design: content is changed in the admin, or by an AI assistant
through MCP. More in [docs/API.md](docs/API.md) (Swedish).

## Media

Uploads go to `public/media/YYYY/MM/` (change it with `ZEEMS_MEDIA_PATH`), so
the web server serves them directly and static builds copy them along.

- Accepted: JPEG, PNG, GIF, WebP and PDF, checked by the file's contents, not
  its name. SVG is not accepted, as it can carry scripts.
- JPEG and PNG are re-encoded: EXIF data such as GPS position is removed,
  photos are turned upright, and anything larger than 2560 px is scaled down.
- Each image gets WebP versions at 480, 960 and 1600 px (and AVIF, when PHP's
  GD supports it).
- Images from the library in page content render as `<picture>` with `srcset`,
  `width`/`height` (no layout shift) and lazy loading; the first image loads
  with high priority instead, as it is often the largest element (LCP). Alt
  text comes from the library unless the content sets its own.
- Images without alt text are flagged in the library and on the dashboard.

## Static mode

Switch the rendering mode under **Settings**. ZeeMS then renders every
published page with the active theme, as an anonymous visitor, and writes:

```
index.html  about/index.html  404.html  sitemap.xml  robots.txt
themes/<theme>/…  _redirects  <old-address>/index.html (forwarding page)
```

to `storage/app/static` (change it with `ZEEMS_STATIC_PATH`). The site is built
in a temporary folder and swapped in when complete, and ZeeMS refuses to
replace a folder it did not create.

- **Automatic**: saving a page, a redirect or the settings rebuilds the site
  after the response is sent. **Publishing** in the admin shows whether the
  built site is up to date, and has *Build now* and *Download as zip*.
- **Terminal**: `php artisan zeems:build` (`--url=` to build for another
  address, `--force` in dynamic mode, `--full` to render every page).
- **Scheduled pages** go live through the Laravel scheduler, which runs
  `zeems:build --if-needed` every minute:
  `* * * * * php artisan schedule:run`
- Pages that Laravel itself serves in static mode are a preview and carry
  `X-Robots-Tag: noindex`, so search engines only index the static site.

### Incremental builds

After the first build, ZeeMS renders **only what a change affects**:

- a page's text: that page
- an entry: the entry in every language, its type's lists, category and tag
  pages and feed, the entries that link to it or that it links to, and pages
  with a list of entries
- a media file: it is copied (or removed), and the pages and entries that
  show it are rendered again, for instance for new alt text
- redirects, `404.html`, `sitemap.xml` and `robots.txt` are written every time

Old addresses are removed when an entry moves or is unpublished. Editing a
draft does not need a build at all. On a site with 300 pages and 300 news
items, a changed page takes 0.1 s instead of 6.5 s.

Changes are logged in the `static_changes` table as they are saved. The
**whole site** is rendered again when something shows on every page: a
page's title or address (it is in the menu), a page that is published or
removed, content types, the settings, the theme or its settings, plugins,
or ZeeMS's own templates. ZeeMS notices the last four by a fingerprint of
them, so a template edited on the server or a plugin updated by hand is
picked up too. *Rebuild everything* under **Publishing**, `--full` and
`build_site` with `full` render everything when asked.

Pages are replaced one file at a time, so visitors get the old page or the
new one, never half of it. Full builds still swap in a whole new folder.

Themes should wrap anything meant for signed-in users in `@staff … @endstaff`
rather than `@auth`, so it never ends up in the static files.

### Sending the site

Under **Publishing → Send the site**, choose where the built site goes:

| Target | What you enter | How changes are found |
| --- | --- | --- |
| FTP / FTPS | server, username, password, folder | a manifest on the server |
| SFTP | server, password or private key, folder | a manifest on the server |
| S3 and S3-compatible | bucket, region, endpoint (R2, B2, Spaces, MinIO), keys | a manifest in the bucket |
| Netlify | site ID, personal access token | Netlify's file digests |
| Cloudflare Pages | account ID, project, API token, branch (optional) | Cloudflare's file hashes |
| Git (GitHub Pages, GitLab Pages, Codeberg …) | repository, branch, folder, token | a commit only when something changed |

- Only files that changed are sent. Assets go first and HTML last, with
  `index.html` at the very end, so visitors never get a page whose images
  are not there yet.
- ZeeMS only deletes files it put there itself (listed in
  `.zeems-manifest.json`); anything else in the folder is left alone.
- S3 objects get a `Content-Type` and `Cache-Control` (a year for media,
  a day for theme files, revalidate for pages). Requests are signed with AWS
  Signature Version 4, so no AWS SDK is needed.
- SFTP pins the server's host key on the first connection
  (`SHA256:…`, as `ssh-keygen -lf` shows it); later connections must match.
- Passwords, keys and tokens are stored encrypted with `APP_KEY` and are
  never shown again.
- With *Send automatically after every build* on, every build (automatic,
  *Build now* or `zeems:build`) is followed by a send.
- **Cloudflare Pages** uses Direct Upload, like `wrangler pages deploy`:
  ZeeMS asks which files Cloudflare lacks, sends those, and creates a
  deployment. `_redirects` gives real 301s, and a `_headers` file sets the
  same cache rules as for S3. With a branch other than production, each send
  is a preview at its own address, shown under *Last sent*. Files are named
  by BLAKE3 hashes, computed in PHP and remembered between sends.
- **Git** pushes the site to a branch, in the root or a folder such as
  `docs`, and creates the branch if needed. It keeps a clone next to the
  static site, so only what changed is committed; nothing changed means no
  commit. A `.nojekyll` file is added for GitHub Pages, and files ZeeMS did
  not put there, such as a `README.md` or the `CNAME` for a custom domain,
  stay. HTTPS tokens go to git as a header through its environment, never on
  a command line or in the clone's settings (a token pasted into the address
  is moved to the token field), and SSH addresses use the web server's own
  key. Needs the `git` program on the server.
- **Terminal**: `php artisan zeems:deploy` (`--all` to send every file,
  `--check` to test the connection), or `zeems:build --deploy`.

## Themes

A theme is a folder in `themes/` with a `theme.json`, Blade templates in
`templates/` (`layout`, `home`, `page`, `404`) and files in `assets/`. A theme
puts `<x-zeems.head :seo="$seo" />` in its `<head>` and `<x-zeems.consent />`
before `</body>`; ZeeMS fills in everything for SEO and analytics. Templates a
theme leaves out come from `zee-starter`.

A theme can also change how a block looks: `templates/blocks/<type>.blade.php`
replaces the default in `resources/views/blocks/`.

`theme.json` takes the same fields as `plugin.json` (`name`, `version`,
`description`, `author`, `requires`, …), plus `screenshot`: a picture in
`assets/` shown under **Themes**. There, administrators upload a theme as a zip
and **preview** it: the public site is shown with that theme to them alone,
with a bar to activate it or stop the preview, while visitors and static
builds keep the active theme.

### Customizing a theme

**Themes → Customize** sets the site's **logo** and **icon** (favicon) from
the media library, and whatever a theme offers in the `settings` of its
`theme.json`: colors, fonts, sizes, choices. Colors and fonts change in a
preview beside the form as you pick them, and colors that are hard to read
against each other are marked with their WCAG contrast ratio.

- Fonts are **font stacks of fonts already on the visitor's device** (serif,
  humanist, rounded …), so nothing is downloaded and no visitor data goes to a
  font service. A theme can bring its own fonts as woff2 files.
- A setting with `"css": "--accent"` becomes a CSS custom property in every
  page's `<head>`; settings with `"scheme": "dark"` apply in dark mode. Other
  settings are read in templates with `$theme->setting('key')`.
- The logo goes in the theme's header (`$site['logo']`) and in `Organization`
  structured data on the home page.
- Each theme keeps its own values; only what differs from the theme's default
  is stored, so a theme update's new defaults reach sites that never changed
  them. Static builds are rebuilt when the settings change.
- AI assistants use `get_theme_settings` and `update_theme_settings`.

Zee Starter offers colors for light and dark mode, always light or dark,
fonts for text and headings, text size, logo height and button shape. How to
add settings to a theme: [docs/THEMES.md](docs/THEMES.md).

## Requirements

- PHP 8.3+ with `ctype`, `curl`, `dom`, `fileinfo`, `mbstring`, `openssl`, `pdo`, `tokenizer`, `xml`
- MariaDB 10.6+, MySQL 8+ or SQLite 3
- Recommended: `gd` or `imagick`, `intl`, `zip`, `ftp` (for FTP deploys), OPcache

## Installation

### In the browser (like Nextcloud and Craft)

1. Put the files on your server and point the web root at the `public/` folder.
2. Run `composer install --no-dev` (release zips will ship with `vendor/` included).
3. Open the site in a browser. You are sent to `/install`, which walks you through:
   language → server requirements → database → site → administrator → install.

ZeeMS creates `.env` with an application key on the first request. The
installer writes your settings to it, creates the tables and your account, and
then locks itself (`storage/app/zeems/installed.json`).

### In the terminal

```sh
composer install
php artisan zeems:install
```

The command asks for anything you don't pass as an option, so it also works
unattended, for example in CI:

```sh
php artisan zeems:install --no-interaction \
  --db-driver=mariadb --db-host=127.0.0.1 --db-database=zeems \
  --db-username=zeems --db-password=secret \
  --site-name="My site" --site-url=https://example.com \
  --locale=en --timezone=Europe/Stockholm --mode=dynamic \
  --admin-name="Admin" --admin-email=admin@example.com --admin-password="a long password"
```

To reinstall, delete `storage/app/zeems/installed.json`.

## Development

```sh
composer install
php artisan serve      # then open http://localhost:8000/install
php artisan test
```

## License

ZeeMS is free software, licensed under the
[GNU General Public License v3.0 or later](LICENSE).
