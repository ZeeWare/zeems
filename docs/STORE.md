# The plugin and theme store

Administrators find, install and update plugins and themes under **Store** in
the admin. The store reads a **registry**: a JSON index of plugins and themes,
with signed zip files for each release. Anyone can run a registry, so a
company can have its own.

## Setting up a site

In `.env`:

```sh
ZEEMS_STORE_REGISTRY=https://registry.example.com/index.json
ZEEMS_STORE_PUBLIC_KEYS=base64-public-key
```

- The registry is an `https://` address, or a path on the server
  (`/srv/registry/index.json`), which is read on every visit to the store.
- ZeeMS installs only releases signed by one of the public keys. List two,
  separated by a comma, while a registry moves to a new key (see below).
- `ZEEMS_STORE=false` turns the store off. `ZEEMS_STORE_HEALTH_CHECK=false`
  skips the check described under *Updates*.
- Only administrators use the store: plugins need `plugins.manage`, themes
  `themes.manage`.

The registry is fetched at most once a day, and kept in
`storage/app/zeems/registry.json`. **Check now** in the store fetches it at
once. If it cannot be fetched, the last copy is used and the error is shown.

## Updates

The scheduler runs `zeems:updates --refresh` every night, and the admin menu
shows how many updates there are. Under **Store → Updates**, each update lists
what changed in every version since the installed one. Update one at a time,
or all at once.

For each update ZeeMS:

1. downloads the zip and checks its SHA-256 and its signature,
2. keeps a copy of the installed version,
3. installs the new version, and for an enabled plugin runs its new migrations
   and `activate()`,
4. loads the plugin or theme in a separate PHP process (`zeems:check-package`):
   a plugin is booted, a theme's templates are compiled and checked for syntax
   errors,
5. puts the copy back if any step failed, and says why.

Migrations that already ran are not undone, so write migrations that the
previous version can live with (add columns and tables; do not drop or rename
in the same release).

In the terminal: `php artisan zeems:updates` lists the updates,
`--install` installs them, and `zeems:updates plugin:gallery --install`
installs one.

## Publishing a plugin or theme

Create a key once, and keep the secret key out of version control:

```sh
php artisan zeems:package:keygen --out=zeems-package.key
```

Build and sign a release:

```sh
php artisan zeems:package plugins/hello --key=zeems-package.key
```

This writes `dist/hello-1.0.0.zip` (the files in one `hello/` folder, without
`.git`, `node_modules`, `.env` and other development files; list more folders
in a `.zeemsignore` file) and prints the release's entry for the registry,
with its SHA-256 and signature. `ZEEMS_PACKAGE_KEY` can hold the secret key
instead of `--key`.

To add the release to a registry directly:

```sh
php artisan zeems:package plugins/hello --key=zeems-package.key \
    --registry=../registry/index.json --out=../registry/packages \
    --changelog="Fixes the greeting in Swedish."
```

The package's name, description, author, homepage and license come from its
`plugin.json` or `theme.json`. Categories, pictures and `verified` are left as
the registry has them.

### The official registry

Plugins and themes are published to the official registry with a pull request
to its repository, adding the zip and the entry from `zeems:package`. The
registry's maintainers review the code, set `"verified": true` and sign the
release with the registry's key. Releases from the official registry are
therefore signed by the registry, not by their authors, and only those marked
**Verified** in the store have had their code reviewed.

## The registry format

```json
{
    "schema": 1,
    "categories": {
        "seo": {"en": "Search engines", "sv": "Sökmotorer"},
        "design": "Design"
    },
    "packages": [
        {
            "type": "plugin",
            "slug": "hello",
            "name": {"en": "Hello", "sv": "Hej"},
            "description": {"en": "Says hello.", "sv": "Säger hej."},
            "details": {"en": "A longer text for the package's page."},
            "author": "You",
            "homepage": "https://example.com/hello",
            "license": "GPL-3.0-or-later",
            "categories": ["seo"],
            "verified": true,
            "icon": "icons/hello.png",
            "screenshots": ["screenshots/hello-1.png"],
            "releases": [
                {
                    "version": "1.1.0",
                    "released": "2026-12-01",
                    "requires": {"zeems": ">=0.1", "php": ">=8.3"},
                    "download": "packages/hello-1.1.0.zip",
                    "size": 18233,
                    "sha256": "…",
                    "signature": "…",
                    "changelog": {"en": "Fixes the greeting.", "sv": "Rättar hälsningen."}
                }
            ]
        }
    ]
}
```

- `type` is `plugin` or `theme`. Texts are a string or one per language.
- Addresses (`download`, `icon`, `screenshots`) are `https://` addresses or
  relative to the registry's address. Pictures are shown only from web
  addresses, so a registry on the server's disk has no pictures.
- The store offers the newest release whose `requires` the server meets, and
  shows the others with the reason they cannot be installed.
- Entries ZeeMS cannot read are skipped. A registry with a higher `schema`
  than ZeeMS knows is refused.

### Signatures

A release is signed with Ed25519 over this text, with the lines joined by
`\n`:

```
zeems-package-v1
plugin
hello
1.1.0
<sha256 of the zip, lower case>
```

So a signature cannot be moved to another package, type or version, and the
zip must match the SHA-256. Keys and signatures are base64.

### A new key

1. Create a new key with `zeems:package:keygen`.
2. Publish the new public key, and ask sites to list both:
   `ZEEMS_STORE_PUBLIC_KEYS=old-key,new-key`.
3. Sign new releases with the new key, and sign the existing releases again.
4. When sites have the new key, remove the old one.

If a secret key leaks, sign every release again with a new key at once, and
ask sites to remove the old key: until they do, a release signed with the
leaked key is accepted.
