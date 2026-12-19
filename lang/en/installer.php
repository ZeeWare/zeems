<?php

return [
    'title' => 'Install ZeeMS',
    'next' => 'Continue',
    'back' => 'Back',
    'steps' => [
        'welcome' => 'Welcome',
        'requirements' => 'Requirements',
        'database' => 'Database',
        'site' => 'Site',
        'admin' => 'Administrator',
        'review' => 'Install',
        'done' => 'Done',
    ],

    'welcome' => [
        'heading' => 'Welcome to ZeeMS',
        'intro' => 'This wizard sets up your site in a few minutes. Have your database name, user and password ready.',
        'language' => 'Language',
    ],

    'requirements' => [
        'heading' => 'Server requirements',
        'intro' => 'ZeeMS checks that your server has what it needs.',
        'required' => 'Required',
        'recommended' => 'Recommended',
        'failed' => 'Fix the required items marked in red, then reload this page.',
        'warnings' => 'Recommended items are not needed to install, but some features will be missing without them.',
        'recheck' => 'Check again',
    ],

    'database' => [
        'heading' => 'Database',
        'intro' => 'ZeeMS stores content in MariaDB or MySQL. SQLite is fine for trying ZeeMS out.',
        'driver' => 'Database type',
        'host' => 'Host',
        'port' => 'Port',
        'name' => 'Database name',
        'sqlite_path' => 'Database file',
        'sqlite_hint' => 'Leave empty to use :path',
        'username' => 'Username',
        'password' => 'Password',
        'password_hint' => 'Leave empty if the user has no password.',
        'prefix' => 'Table prefix',
        'prefix_hint' => 'Optional. Useful when several applications share one database, e.g. zee_',
        'test' => 'Test connection and continue',
        'failed' => 'Could not connect: :error',
        'sqlite_dir_not_writable' => 'The folder :dir does not exist or is not writable.',
    ],

    'site' => [
        'heading' => 'Your site',
        'name' => 'Site name',
        'url' => 'Site address (URL)',
        'locale' => 'Site and admin language',
        'timezone' => 'Time zone',
        'mode' => 'Rendering mode',
        'modes' => [
            'dynamic' => 'Dynamic',
            'dynamic_hint' => 'Pages are rendered on every request. Needed for forms, search and logins on the site.',
            'static' => 'Static',
            'static_hint' => 'Pages are rendered to plain HTML when you publish. Fast, cheap and secure to host anywhere.',
        ],
        'mode_hint' => 'You can change this later.',
    ],

    'admin' => [
        'heading' => 'Administrator account',
        'intro' => 'This is the account you will sign in to the admin with.',
        'name' => 'Name',
        'email' => 'Email',
        'password' => 'Password',
        'password_hint' => 'At least 10 characters.',
        'password_confirmation' => 'Repeat password',
    ],

    'review' => [
        'heading' => 'Ready to install',
        'intro' => 'Check your answers. Installing creates the database tables and your account.',
        'install' => 'Install ZeeMS',
        'installing' => 'Installing…',
        'edit' => 'Edit',
        'failed' => 'Installation failed: :error',
    ],

    'done' => [
        'heading' => 'ZeeMS is installed',
        'intro' => 'Your site is ready, and you are signed in. The installer is now locked.',
        'admin' => 'Go to the admin',
        'site' => 'View the site',
    ],

    'sample' => [
        'title' => 'Welcome',
        'slug' => 'home',
        'intro' => "Your new ZeeMS site is up and running.\n\nEdit this page in the admin under **Pages**, or create new ones. Pages are built from blocks: text, headings, images, buttons, FAQs and videos. Every page gets search-engine friendly titles, descriptions, structured data and a place in the sitemap automatically.",
        'next_heading' => 'Next steps',
        'next' => "- Add your Google Analytics 4 measurement ID under **Settings**\n- Write a meta description for this page\n- Create your first pages",
    ],
];
