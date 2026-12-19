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

];
