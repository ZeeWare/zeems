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

];
