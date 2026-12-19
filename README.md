# ZeeMS

ZeeMS is an open-source CMS built on Laravel, with first-class **SEO** and
**Google Analytics 4** integration. One codebase serves a site either
**dynamically** (rendered on each request) or **statically** (rendered to plain
HTML on publish).

> Status: early development. See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
> (Swedish) for the plan.

## What works today

- **Installer** in the browser or the terminal (English and Swedish)
- **Pages** written in Markdown, with drafts, scheduling and a home page
- **SEO**: titles, meta descriptions, canonical URLs, noindex, Open Graph and
  Twitter cards, JSON-LD (WebSite, WebPage, BreadcrumbList), `sitemap.xml`,
  `robots.txt`, a Google result preview in the editor, automatic 301 redirects
  when an address changes, a redirect manager and an SEO health panel
- **Google Analytics 4** with Consent Mode v2 and a built-in cookie banner
- **Themes** in `themes/`, with the `zee-starter` theme included

Coming next: media library, a visual block editor, static site builds, GA4
statistics in the admin, and plugins.

## Themes

A theme is a folder in `themes/` with a `theme.json`, Blade templates in
`templates/` (`layout`, `home`, `page`, `404`) and files in `assets/`. A theme
puts `<x-zeems.head :seo="$seo" />` in its `<head>` and `<x-zeems.consent />`
before `</body>`; ZeeMS fills in everything for SEO and analytics. Templates a
theme leaves out come from `zee-starter`.

## Requirements

- PHP 8.3+ with `ctype`, `curl`, `dom`, `fileinfo`, `mbstring`, `openssl`, `pdo`, `tokenizer`, `xml`
- MariaDB 10.6+, MySQL 8+ or SQLite 3
- Recommended: `gd` or `imagick`, `intl`, `zip`, OPcache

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
