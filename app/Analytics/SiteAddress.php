<?php

namespace App\Analytics;

use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Page;

/**
 * Which page or entry of the site an address from Google is: for the
 * statistics, so a row can show the title and link to the editor.
 */
final class SiteAddress
{
    /** @var array<string, array{title: string, kind: string, id: int, admin_url: string}|null> */
    private static array $found = [];

    /** @return array{title: string, kind: string, id: int, admin_url: string}|null */
    public static function find(string $address): ?array
    {
        if (array_key_exists($address, self::$found)) {
            return self::$found[$address];
        }

        $host = parse_url($address, PHP_URL_HOST);
        $path = (string) (parse_url($address, PHP_URL_PATH) ?? $address);
        [$language, $rest] = ($own = Languages::forHost(is_string($host) ? $host : null))
            ? [$own, trim($path, '/')]
            : Languages::split($path, all: true);
        $rest = strtolower(rawurldecode($rest));

        $page = $rest === ''
            ? Page::query()->where('locale', $language->code)->where('is_home', true)->first(['id', 'title'])
            : Page::query()->where('locale', $language->code)->where('slug', $rest)->first(['id', 'title']);

        if ($page) {
            return self::$found[$address] = ['title' => $page->title, 'kind' => 'page', 'id' => $page->id, 'admin_url' => route('admin.pages.edit', $page->id)];
        }

        $segments = explode('/', $rest);
        $type = count($segments) === 2 ? ContentType::forPrefix($segments[0], $language->code) : null;
        $entry = $type?->entries()->where('locale', $type->contentLocale($language->code))->where('slug', $segments[1])->first(['id', 'title', 'content_type_id']);

        return self::$found[$address] = $entry
            ? ['title' => $entry->title, 'kind' => 'entry', 'id' => $entry->id, 'admin_url' => route('admin.entries.edit', [$type, $entry->id])]
            : null;
    }

    /** For tests and long processes: forget what was found. */
    public static function flush(): void
    {
        self::$found = [];
    }
}
