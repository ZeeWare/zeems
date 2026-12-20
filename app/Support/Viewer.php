<?php

namespace App\Support;

/**
 * Who is looking at the public site. Static builds always render as an
 * anonymous visitor, even when a signed-in user starts the build, so drafts,
 * edit links and the like never end up in the published HTML.
 */
class Viewer
{
    public static function isStaff(): bool
    {
        if (self::isStaticBuild()) {
            return false;
        }

        return auth()->check();
    }

    public static function isStaticBuild(): bool
    {
        return app()->bound('zeems.static_build');
    }
}
