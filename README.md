# ZeeMS

ZeeMS is an open-source CMS built on Laravel, with first-class **SEO** and
**Google Analytics 4** integration. One codebase serves a site either
**dynamically** (rendered on each request) or **statically** (rendered to plain
HTML on publish).

> Status: early development. The installer, sign-in and admin shell are done;
> content, themes, SEO, GA4 and plugins come next. See
> [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) (Swedish) for the plan.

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
