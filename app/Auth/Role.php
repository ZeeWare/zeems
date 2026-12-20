<?php

namespace App\Auth;

/**
 * What a user may do in the admin. Each role has a fixed set of permissions;
 * themes and plugins check permissions, never role names.
 */
enum Role: string
{
    /** Everything: users, settings, where the site is sent. */
    case Admin = 'admin';

    /** All content: publishes any page, handles redirects, builds and sends the site. */
    case Editor = 'editor';

    /** Writes their own pages and sends them for review; cannot publish. */
    case Author = 'author';

    /** Reads statistics only. */
    case Analyst = 'analyst';

    /** @return list<string> */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::ALL,
            self::Editor => [
                Permission::PAGES_CREATE, Permission::PAGES_EDIT_ANY, Permission::PAGES_PUBLISH,
                Permission::MEDIA_UPLOAD, Permission::MEDIA_MANAGE_ANY,
                Permission::REDIRECTS_MANAGE, Permission::SITE_PUBLISH, Permission::ANALYTICS_VIEW,
                Permission::FORMS_MANAGE,
            ],
            self::Author => [Permission::PAGES_CREATE, Permission::MEDIA_UPLOAD, Permission::ANALYTICS_VIEW],
            self::Analyst => [Permission::ANALYTICS_VIEW],
        };
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    public function label(): string
    {
        return __('admin.roles.'.$this->value.'.name');
    }

    public function description(): string
    {
        return __('admin.roles.'.$this->value.'.description');
    }
}
