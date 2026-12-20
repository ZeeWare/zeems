<?php

namespace App\Languages;

use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Static\StaticSite;
use Illuminate\Support\Facades\DB;

/**
 * Changes to the site's languages, from the admin: adding, changing and
 * removing languages and choosing the main one. Addresses that change
 * (a new prefix, a new main language) get 301 redirects.
 */
final class LanguageSettings
{
    /** Per-language site settings: "site.name.en" and so on. */
    public const TRANSLATED_SETTINGS = ['site.name', 'site.tagline'];

    /**
     * Save the list of languages, the main language and whether it has a
     * prefix too.
     *
     * @param  list<array{code: string, name: string, region: ?string, prefix: string, published: bool}>  $languages
     */
    public static function save(array $languages, string $main, ?bool $prefixMain = null): void
    {
        DB::transaction(function () use ($languages, $main, $prefixMain) {
            $before = self::paths();
            $oldMain = Languages::defaultCode();

            if ($main !== $oldMain) {
                self::switchMain($oldMain, $main);
            }

            Setting::put(['site.languages' => array_values($languages), 'site.locale' => $main]
                + ($prefixMain === null ? [] : ['site.prefix_main' => $prefixMain]));
            ContentType::flushCache();

            self::redirect($before, self::paths());
        });

        StaticSite::contentChanged();
    }

    /** Move a language one step up (-1) or down (1) in the site's order: the language switcher's. */
    public static function move(string $code, int $step): void
    {
        $languages = array_values(array_map(fn (Language $l) => self::item($l), Languages::all()));
        $at = array_search($code, array_column($languages, 'code'), true);
        $to = $at === false ? false : $at + $step;

        if ($to === false || $to < 0 || $to >= count($languages)) {
            return;
        }

        [$languages[$at], $languages[$to]] = [$languages[$to], $languages[$at]];
        Setting::put(['site.languages' => $languages]);
        StaticSite::contentChanged();
    }

    /** Remove a language that has no pages or entries left. */
    public static function remove(string $code): void
    {
        $languages = array_values(array_filter(
            array_map(fn (Language $l) => self::item($l), Languages::all()),
            fn (array $item) => $item['code'] !== $code,
        ));

        $values = ['site.languages' => $languages];
        foreach (self::TRANSLATED_SETTINGS as $key) {
            $values[$key.'.'.$code] = null;
        }

        Setting::put($values);
        StaticSite::contentChanged();
    }

    /** Whether anything is written in a language. */
    public static function hasContent(string $code): bool
    {
        return Page::query()->where('locale', $code)->exists() || Entry::query()->where('locale', $code)->exists();
    }

    /** @return array<string, mixed> */
    public static function item(Language $language): array
    {
        return [
            'code' => $language->code,
            'name' => $language->name,
            'region' => $language->region,
            'prefix' => $language->prefix,
            'published' => $language->published,
            'domain' => $language->domain,
            'deploy_target' => $language->deployTarget,
        ];
    }

    /**
     * The address of everything on the site, by a key that stays the same
     * when the address changes.
     *
     * @return array<string, string>
     */
    public static function paths(): array
    {
        ContentType::flushCache();
        $paths = [];

        foreach (Page::query()->get(['id', 'locale', 'slug', 'is_home']) as $page) {
            $paths['page:'.$page->id] = $page->language()->link($page->is_home ? '/' : '/'.$page->slug);
        }

        foreach (ContentType::query()->get() as $type) {
            foreach (Languages::all() as $code => $language) {
                $paths['type:'.$type->id.':'.$code] = $language->link('/'.$type->prefixFor($code));
            }

            foreach ($type->entries()->get(['id', 'content_type_id', 'locale', 'slug']) as $entry) {
                $entry->setRelation('contentType', $type);
                $paths['entry:'.$entry->id] = $type->isTranslatable()
                    ? $entry->language()->link('/'.$type->prefixFor($entry->locale).'/'.$entry->slug)
                    : $entry->path();
            }
        }

        return $paths;
    }

    /**
     * 301 redirects from the addresses that changed, also to a language's
     * own domain. Never from "/": that is always some language's home page.
     *
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     */
    public static function redirect(array $before, array $after): int
    {
        $count = 0;

        foreach ($before as $key => $old) {
            // Never from "/", nor from another domain's address: that host is not this site's to answer.
            if (isset($after[$key]) && $after[$key] !== $old && $old !== '/' && str_starts_with($old, '/')) {
                Redirect::remember($old, $after[$key]);
                $count++;
            }
        }

        return $count;
    }

    /**
     * A new main language: what was stored for it (its site name, the
     * content types' prefixes and names) becomes the main values, and the
     * old main values move to the old main language.
     */
    private static function switchMain(string $old, string $new): void
    {
        $values = [];

        foreach (self::TRANSLATED_SETTINGS as $key) {
            $values[$key.'.'.$old] = Setting::get($key);
            $values[$key] = filled(Setting::get($key.'.'.$new)) ? Setting::get($key.'.'.$new) : Setting::get($key);
            $values[$key.'.'.$new] = null;
        }

        Setting::put($values);

        foreach (ContentType::query()->get() as $type) {
            $languages = (array) ($type->languages ?? []);
            $theirs = (array) ($languages[$new] ?? []);
            $languages[$old] = [
                'prefix' => $type->getRawOriginal('prefix'),
                'name' => $type->getRawOriginal('name'),
                'name_plural' => $type->getRawOriginal('name_plural'),
            ];
            unset($languages[$new]);

            $type->forceFill([
                'prefix' => ($theirs['prefix'] ?? '') ?: $type->getRawOriginal('prefix'),
                'name' => ($theirs['name'] ?? '') ?: $type->getRawOriginal('name'),
                'name_plural' => ($theirs['name_plural'] ?? '') ?: $type->getRawOriginal('name_plural'),
                'languages' => $languages,
            ])->saveQuietly();
        }
    }
}
