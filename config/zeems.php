<?php

return [

    /*
    | The ZeeMS version, written to the install lock file.
    */
    'version' => '0.1.0-dev',

    /*
    | Where the installer stores its lock file. While this file is missing,
    | every web request is sent to the installation wizard.
    */
    'lock_path' => env('ZEEMS_LOCK_PATH', storage_path('app/zeems/installed.json')),

    /*
    | The environment file the installer writes to.
    */
    'env_path' => env('ZEEMS_ENV_PATH', base_path('.env')),

    /*
    | Languages the installer and the admin are translated into.
    */
    'locales' => [
        'en' => 'English',
        'sv' => 'Svenska',
    ],

    /*
    | Database drivers the installer offers.
    */
    'database_drivers' => [
        'mariadb' => 'MariaDB',
        'mysql' => 'MySQL',
        'sqlite' => 'SQLite',
    ],

    /*
    | Rendering modes: "dynamic" renders pages on each request, "static"
    | renders the site to plain HTML files on publish.
    */
    'modes' => ['dynamic', 'static'],

    /*
    | Static mode: the folder the built site is written to. Point a web server
    | at it, or download it as a zip from the admin. ZeeMS replaces the folder
    | on each build, so only ever point this at a folder ZeeMS owns.
    */
    'static' => [
        'path' => env('ZEEMS_STATIC_PATH', storage_path('app/static')),
    ],

    /*
    | Media library. Files live inside public/ so the web server serves them
    | directly, also on hosts without symlinks, and are copied into static builds.
    */
    'media' => [
        'path' => env('ZEEMS_MEDIA_PATH', public_path('media')),
        'url_prefix' => 'media',
        'max_kb' => (int) env('ZEEMS_MEDIA_MAX_KB', 20480),
        // Originals larger than this (px, longest side) are scaled down on upload.
        'max_dimension' => 2560,
        // Responsive widths generated for each image, as WebP and (when the server supports it) AVIF.
        'widths' => [480, 960, 1600],
        'quality' => 82,
    ],

    /*
    | Plugins: one folder per plugin in plugins/. Uploads let administrators
    | install plugins from a zip file in the admin; turn them off to allow
    | only plugins put on the server by hand. Safe mode boots no plugins, so
    | one that breaks the site can still be disabled in the admin.
    */
    'plugins' => [
        'path' => env('ZEEMS_PLUGINS_PATH', base_path('plugins')),
        'uploads' => (bool) env('ZEEMS_PLUGIN_UPLOADS', true),
        'safe_mode' => (bool) env('ZEEMS_SAFE_MODE', false),
        'max_upload_kb' => 20480,
    ],

    /*
    | Themes: one folder per theme in themes/, each with a theme.json. Uploads
    | let administrators install themes from a zip file in the admin.
    */
    'themes' => [
        'path' => env('ZEEMS_THEMES_PATH', base_path('themes')),
        'uploads' => (bool) env('ZEEMS_THEME_UPLOADS', true),
    ],

    /*
    | The plugin and theme store. The registry is a JSON index of plugins and
    | themes (see docs/STORE.md): an https:// address, or a path on the server.
    | Every release in it is signed with Ed25519, and ZeeMS installs only
    | releases signed by one of the public keys (base64, separated by commas).
    | List two keys while moving a registry to a new key.
    */
    'store' => [
        'enabled' => (bool) env('ZEEMS_STORE', true),
        'registry' => env('ZEEMS_STORE_REGISTRY', ''),
        'public_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('ZEEMS_STORE_PUBLIC_KEYS', ''))))),
        // The registry is fetched again when the copy is older than this.
        'max_age_hours' => 24,
        'cache_path' => storage_path('app/zeems/registry.json'),
        'max_download_kb' => 51200,
        // Check that an updated plugin or theme still loads, in a separate PHP process.
        'health_check' => (bool) env('ZEEMS_STORE_HEALTH_CHECK', true),
    ],

    /*
    | Updates of ZeeMS itself (see docs/UPDATES.md). The feed is a JSON list
    | of releases: an https:// address, or a path on the server. Each release
    | is a zip of ZeeMS signed with Ed25519, and only releases signed by one
    | of the public keys (base64, separated by commas) are installed.
    |
    | method: "auto" updates from the admin, unless the site is a Git
    | checkout; "zip" always does; "git" and "composer" only tell when a new
    | version exists and how to update; "none" turns the check off.
    */
    'updates' => [
        'feed' => env('ZEEMS_UPDATES_FEED', ''),
        'public_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('ZEEMS_UPDATES_PUBLIC_KEYS', ''))))),
        'method' => env('ZEEMS_UPDATES_METHOD', 'auto'),
        // The ZeeMS folder that updates replace files in.
        'root' => env('ZEEMS_UPDATES_ROOT', base_path()),
        // The PHP command line program, for migrations and checks after an
        // update. Found automatically when empty.
        'php' => env('ZEEMS_PHP_BINARY', ''),
        'max_age_hours' => 24,
        'cache_path' => storage_path('app/zeems/updates.json'),
        'max_download_kb' => 204800,
        // Run migrations and check that the site answers, in a separate PHP process.
        'health_check' => (bool) env('ZEEMS_UPDATES_HEALTH_CHECK', true),
    ],

    /*
    | The MCP server, for AI assistants: Streamable HTTP at /mcp, and stdio
    | with `php artisan zeems:mcp`. Each person creates a personal access
    | token under My account; the assistant gets exactly their role.
    */
    'mcp' => [
        'enabled' => (bool) env('ZEEMS_MCP', true),
        // Requests per minute and token.
        'per_minute' => (int) env('ZEEMS_MCP_PER_MINUTE', 120),
    ],

    /*
    | Forms: visitors' answers are posted to /zeems/forms/<handle>, also from
    | static sites. Each visitor may send this many forms a minute.
    */
    'forms' => [
        'per_minute' => (int) env('ZEEMS_FORMS_PER_MINUTE', 10),
    ],

    /*
    | The headless API at /api/v1 (see docs/API.md). Turned on and off in the
    | admin; this is a hard switch for the server. Requests per minute and
    | key (or address, without a key).
    */
    'api' => [
        'enabled' => (bool) env('ZEEMS_API', true),
        'per_minute' => (int) env('ZEEMS_API_PER_MINUTE', 300),
        'max_per_page' => 100,
    ],

];
