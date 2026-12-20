<?php

namespace App\Auth;

/**
 * The permissions ZeeMS checks. Each one is a Laravel gate with the same
 * name, so `@can('pages.publish')` and `->middleware('can:pages.publish')` work.
 */
final class Permission
{
    public const PAGES_CREATE = 'pages.create';

    public const PAGES_EDIT_ANY = 'pages.edit_any';

    public const PAGES_PUBLISH = 'pages.publish';

    public const MEDIA_UPLOAD = 'media.upload';

    public const MEDIA_MANAGE_ANY = 'media.manage_any';

    public const REDIRECTS_MANAGE = 'redirects.manage';

    /** Build the static site, download it and send it. */
    public const SITE_PUBLISH = 'site.publish';

    /** Choose where the static site is sent, and its passwords. */
    public const DEPLOY_CONFIGURE = 'deploy.configure';

    public const ANALYTICS_VIEW = 'analytics.view';

    public const SETTINGS_MANAGE = 'settings.manage';

    public const USERS_MANAGE = 'users.manage';

    /** Install, enable, configure and delete plugins. */
    public const PLUGINS_MANAGE = 'plugins.manage';

    /** Install, preview, activate and delete themes. */
    public const THEMES_MANAGE = 'themes.manage';

    /** Create and change content types and their fields. */
    public const CONTENT_TYPES_MANAGE = 'content_types.manage';

    /** Create forms and read what visitors send. */
    public const FORMS_MANAGE = 'forms.manage';

    /** Update ZeeMS itself, and choose automatic updates. */
    public const ZEEMS_UPDATE = 'zeems.update';

    public const ALL = [
        self::PAGES_CREATE, self::PAGES_EDIT_ANY, self::PAGES_PUBLISH,
        self::MEDIA_UPLOAD, self::MEDIA_MANAGE_ANY, self::REDIRECTS_MANAGE,
        self::SITE_PUBLISH, self::DEPLOY_CONFIGURE, self::ANALYTICS_VIEW,
        self::SETTINGS_MANAGE, self::USERS_MANAGE, self::PLUGINS_MANAGE, self::THEMES_MANAGE, self::CONTENT_TYPES_MANAGE,
        self::FORMS_MANAGE, self::ZEEMS_UPDATE,
    ];
}
