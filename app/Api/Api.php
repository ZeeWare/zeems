<?php

namespace App\Api;

use App\Models\Setting;

/** The headless API's settings (Settings → Headless API). */
final class Api
{
    public const VERSION = 'v1';

    /** On in the admin, and not turned off on the server. */
    public static function enabled(): bool
    {
        return (bool) config('zeems.api.enabled', true) && (bool) Setting::get('api.enabled', false);
    }

    /** Published content can be read without a key. */
    public static function isPublic(): bool
    {
        return (bool) Setting::get('api.public', true);
    }

    /** The front end's address, for links and canonical URLs: "https://www.example.com". */
    public static function siteUrl(): ?string
    {
        $url = Setting::get('api.site_url');

        return is_string($url) && $url !== '' ? rtrim($url, '/') : null;
    }

    /** Browsers on these origins may read the API. Empty: any origin. @return list<string> */
    public static function origins(): array
    {
        return array_values(array_filter((array) Setting::get('api.origins', []), 'is_string'));
    }

    /** @return list<string> Addresses told when content changes. */
    public static function webhooks(): array
    {
        return array_values(array_filter((array) Setting::get('api.webhooks', []), 'is_string'));
    }

    /** ZeeMS's own address, where the API and the media files are. */
    public static function ownUrl(): string
    {
        return self::siteUrl()
            ? rtrim((string) (Setting::get('site.url') ?: config('app.url')), '/')
            : rtrim(url('/'), '/');
    }

    /** The address of the API itself. */
    public static function baseUrl(): string
    {
        return self::ownUrl().'/api/'.self::VERSION;
    }

    /**
     * Media files live on ZeeMS, not on the front end: links to them in
     * text, HTML and addresses point there.
     */
    public static function mediaLinks(?string $text): ?string
    {
        if ($text === null || $text === '' || ! self::siteUrl()) {
            return $text;
        }

        $prefix = '/'.trim((string) config('zeems.media.url_prefix'), '/').'/';
        $own = self::ownUrl();
        $text = str_replace(self::siteUrl().$prefix, $own.$prefix, $text);

        return preg_replace('~(^|["\'\s,(])'.preg_quote($prefix, '~').'~', '$1'.$own.$prefix, $text);
    }
}
