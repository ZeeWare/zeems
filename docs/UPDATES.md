# Updating ZeeMS

When a new version of ZeeMS exists, the admin says so on the dashboard and
in the menu (**Updates**, red for security fixes). An administrator updates
with one click under **Updates**, without FTP or a terminal.

## Setting up a site

In `.env`:

```sh
ZEEMS_UPDATES_FEED=https://updates.example.com/zeems/releases.json
ZEEMS_UPDATES_PUBLIC_KEYS=base64-public-key
```

- The feed is an `https://` address, or a path on the server. It is fetched
  at most once a day (`storage/app/zeems/updates.json`); **Check now** fetches
  it at once.
- ZeeMS installs only releases signed by one of the public keys. List two,
  separated by a comma, while the releases move to a new key.
- Only administrators update ZeeMS (the `zeems.update` permission).

`ZEEMS_UPDATES_METHOD` says how the site is updated:

| Value | |
|---|---|
| `auto` (default) | From the admin, unless the site is a Git checkout (has `.git`) |
| `zip` | From the admin |
| `git` | The admin says a new version exists, and shows `git pull …` |
| `composer` | The admin says a new version exists, and shows `composer update …` |
| `none` | No checks |

## What an update does

1. Downloads the zip, and checks its SHA-256 and signature.
2. Unpacks it into `.zeems-update/` next to ZeeMS, and checks that it is
   ZeeMS, of the version the feed says.
3. Puts the site in maintenance mode (unless it already was).
4. Moves each part of ZeeMS aside and the new one into place: `app/`,
   `bootstrap/`, `config/`, `lang/`, `resources/`, `routes/`, `vendor/`,
   `docs/`, `artisan` and the files beside it, and each entry the release has
   in `public/` and `database/`. Renaming on the same disk is instant, so no
   folder is ever half replaced.
5. In new PHP processes, with the new code: `migrate --force`,
   `optimize:clear` (and `optimize` if the site had cached its
   configuration), and `zeems:check-site`, which renders the home page and
   the sign-in page.
6. If any step fails, or PHP dies, the old parts are moved back and the
   error is shown. Migrations that already ran are not undone.
7. Ends maintenance mode, and deletes the copy of the old version.

Never touched: `.env`, `storage/`, `plugins/`, `themes/`, `public/media`,
and everything in `public/` and `database/` that the release does not have,
such as the SQLite database the installer puts in `database/`. If the site
keeps its own files in a part that would be replaced (a database in `app/`,
say), the update stops before anything changes.

Before updating, the admin warns about installed plugins and themes whose
`requires.zeems` does not match the new version (ZeeMS does not load such
plugins), and about releases that need a newer PHP.

Bundled plugins and themes are not updated with ZeeMS; they are updated from
the store.

What PHP needs: write access to the ZeeMS folder and its parts, the `zip`
extension, and the PHP command line program (found automatically; set
`ZEEMS_PHP_BINARY` if not). `ZEEMS_UPDATES_HEALTH_CHECK=false` skips
`zeems:check-site`.

## Automatic updates

Under **Updates → Automatic updates**, an administrator can let ZeeMS install
bug fix and security releases by itself: releases that change only the last
number (1.2.3 → 1.2.4). The scheduler runs
`zeems:self-update --refresh --auto` every night, with the same checks and
rollback. Larger versions are always installed by an administrator.

## In the terminal

```sh
php artisan zeems:self-update --check   # is there a new version?
php artisan zeems:self-update           # update to the newest
php artisan zeems:check-site            # does the site answer?
```

## Publishing a release

Create a key once with `php artisan zeems:package:keygen --out=zeems-release.key`,
and keep the secret key out of version control. Then, in a clean checkout
with the release's version in `config/zeems.php`:

```sh
composer install --no-dev --optimize-autoloader
npm run build
php artisan zeems:release --key=zeems-release.key \
    --feed=../releases/releases.json --out=../releases \
    --changelog="What changed." [--security] [--requires-php=">=8.3"]
```

This writes `zeems-<version>.zip` (ZeeMS in one `zeems-<version>/` folder,
without `.env`, `.git`, `node_modules`, `tests/`, caches, `public/media` and
database files) and adds the release to the feed. `ZEEMS_RELEASE_KEY` can
hold the secret key instead of `--key`, and `--root` builds another folder
than the current one.

## The feed

```json
{
    "schema": 1,
    "releases": [
        {
            "version": "1.2.4",
            "released": "2027-01-15",
            "security": true,
            "requires": {"php": ">=8.3", "zeems": ">=1.0"},
            "download": "zeems-1.2.4.zip",
            "size": 27058293,
            "sha256": "…",
            "signature": "…",
            "changelog": {"en": "Fixes …", "sv": "Rättar …"}
        }
    ]
}
```

- `requires.zeems` is the versions the release can be installed over, so a
  release can ask sites to pass through an earlier version first.
- `download` is an `https://` address or relative to the feed.
- The admin offers the newest release that runs on the server, and shows what
  changed in every version since the installed one.

A release is signed with Ed25519 over this text, with the lines joined by
`\n`, so a signature for a plugin or theme can never pass for ZeeMS:

```
zeems-core-v1
1.2.4
<sha256 of the zip, lower case>
```
