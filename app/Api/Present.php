<?php

namespace App\Api;

use App\Content\EntrySeo;
use App\Content\Field;
use App\Forms\FormReceiver;
use App\Languages\Language;
use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Form;
use App\Models\Media;
use App\Models\Page;
use App\Seo\SeoMeta;

/**
 * How content looks in the headless API: plain arrays, ready for JSON.
 * Lists get summaries; single items also get blocks, HTML and SEO.
 */
final class Present
{
    /** @return array<string, mixed> */
    public static function language(Language $language): array
    {
        return [
            'code' => $language->code,
            'name' => $language->name,
            'hreflang' => $language->hreflang(),
            'default' => $language->isDefault,
            'dir' => $language->direction(),
            'prefix' => $language->pathPrefix() ?: null,
            'url' => $language->url('/'),
        ];
    }

    /** @return array<string, mixed> */
    public static function pageSummary(Page $page): array
    {
        return Languages::in($page->locale ?: Languages::defaultCode(), fn () => [
            'id' => $page->id,
            'type' => 'page',
            'title' => $page->title,
            'slug' => $page->slug,
            'path' => $page->path(),
            'url' => $page->url(),
            'locale' => $page->locale,
            'is_home' => (bool) $page->is_home,
            'status' => $page->displayStatus(),
            'excerpt' => $page->meta_description ?: $page->excerpt(),
            'image' => self::absolute($page->og_image),
            'published_at' => $page->published_at?->toIso8601String(),
            'updated_at' => $page->updated_at?->toIso8601String(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function page(Page $page, bool $html = true): array
    {
        return Languages::in($page->locale ?: Languages::defaultCode(), fn () => self::pageSummary($page) + array_filter([
            'blocks' => array_values((array) ($page->blocks ?? [])),
            'html' => $html ? Api::mediaLinks($page->html()) : null,
            'seo' => self::seo(SeoMeta::forPage($page)),
            'translations' => self::translations($page),
        ], fn ($v) => $v !== null));
    }

    /** @return array<string, mixed> */
    public static function entrySummary(Entry $entry): array
    {
        $type = $entry->contentType;

        return Languages::in($entry->locale ?: Languages::defaultCode(), fn () => [
            'id' => $entry->id,
            'type' => 'entry',
            'content_type' => $type->handle,
            'title' => $entry->title,
            'slug' => $entry->slug,
            'path' => $entry->path(),
            'url' => $entry->url(),
            'locale' => $entry->locale,
            'status' => $entry->displayStatus(),
            'excerpt' => $entry->meta_description ?: $entry->excerpt(),
            'image' => self::absolute($entry->og_image ?: $entry->image()),
            'fields' => self::fields($entry),
            'published_at' => $entry->published_at?->toIso8601String(),
            'updated_at' => $entry->updated_at?->toIso8601String(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function entry(Entry $entry, bool $html = true): array
    {
        $type = $entry->contentType;

        return Languages::in($entry->locale ?: Languages::defaultCode(), fn () => self::entrySummary($entry) + array_filter([
            // The values as the site shows them: formatted text, or HTML for Markdown, links and images.
            'display' => collect($entry->fieldList())->mapWithKeys(fn ($item) => [$item['field']->key => Api::mediaLinks((string) $item['display'])])->all() ?: null,
            'relations' => self::relations($entry),
            'blocks' => $type->hasBlocks() ? array_values((array) ($entry->blocks ?? [])) : null,
            'html' => $html && $type->hasBlocks() ? Api::mediaLinks($entry->html()) : null,
            'seo' => self::seo(EntrySeo::forEntry($entry)),
            'translations' => self::translations($entry),
        ], fn ($v) => $v !== null));
    }

    /**
     * The entry's fields. Images and files as full addresses; the rest as stored.
     *
     * @return array<string, mixed>
     */
    private static function fields(Entry $entry): array
    {
        $fields = [];

        foreach ($entry->contentType->fieldList() as $field) {
            $value = $entry->field($field->key);
            $fields[$field->key] = in_array($field->type, ['image', 'file'], true) && is_string($value) ? self::absolute($value) : $value;
        }

        return $fields;
    }

    /**
     * The published entries that relation fields link to.
     *
     * @return array<string, list<array<string, mixed>>>|null
     */
    private static function relations(Entry $entry): ?array
    {
        $relations = [];

        foreach ($entry->contentType->fieldList() as $field) {
            if ($field->type === 'entry') {
                $relations[$field->key] = $entry->related($field->key)
                    ->map(fn (Entry $e) => ['id' => $e->id, 'content_type' => $e->contentType->handle, 'title' => $e->title, 'path' => $e->path(), 'url' => $e->url()])
                    ->values()->all();
            }
        }

        return $relations ?: null;
    }

    /** @return array<string, mixed> */
    public static function contentType(ContentType $type): array
    {
        return [
            'handle' => $type->handle,
            'name' => $type->nameFor('name'),
            'name_plural' => $type->nameFor('name_plural'),
            'path' => $type->hasArchive() ? $type->path() : null,
            'url' => $type->hasArchive() ? $type->url() : null,
            'translatable' => $type->isTranslatable(),
            'blocks' => $type->hasBlocks(),
            'per_page' => $type->perPage(),
            'feed' => $type->hasFeed() ? $type->url().'/feed.xml' : null,
            'fields' => array_map(fn (Field $field) => array_filter([
                'key' => $field->key,
                'label' => $field->label,
                'type' => $field->type,
                'required' => $field->required,
                'multiple' => $field->multiple ?: null,
                'target' => $field->target ?: null,
                'options' => $field->options ?: null,
                'terms' => $field->hasTerms() ? array_map(fn ($slug, $label) => ['slug' => $slug, 'label' => $label], array_keys($type->terms($field)), $type->terms($field)) : null,
                'schema' => $field->jsonSchema(),
            ], fn ($v) => $v !== null), $type->fieldList()),
            'entries' => Api::baseUrl().'/content/'.$type->handle,
        ];
    }

    /** @return array<string, mixed> */
    public static function media(Media $media): array
    {
        return [
            'id' => $media->id,
            'url' => self::absolute($media->relativeUrl()),
            'path' => $media->relativeUrl(),
            'name' => $media->original_name,
            'mime_type' => $media->mime_type,
            'size' => (int) $media->size,
            'width' => $media->width ? (int) $media->width : null,
            'height' => $media->height ? (int) $media->height : null,
            'alt' => $media->isImage() ? $media->altFor() : null,
            'variants' => array_map(fn ($variant) => [
                'width' => (int) $variant['width'],
                'format' => $variant['format'],
                'url' => self::absolute('/'.config('zeems.media.url_prefix').'/'.$variant['path']),
            ], array_values((array) ($media->variants ?? []))),
        ];
    }

    /** A form's fields, so a front end can draw it, and where to send it. @return array<string, mixed> */
    public static function form(Form $form): array
    {
        return [
            'handle' => $form->handle,
            'name' => $form->name,
            'action' => Form::receiverBase().$form->receiverPath(),
            'submit_label' => $form->setting('submit_label', __('front.forms.submit')),
            'success_message' => $form->setting('success_message', __('front.forms.sent')),
            'redirect_url' => $form->setting('redirect_url'),
            'honeypot' => FormReceiver::HONEYPOT,
            'fields' => array_map(fn ($field) => $field->toArray() + ['schema' => $field->jsonSchema()], $form->fieldList()),
        ];
    }

    /** @return array<string, mixed> */
    public static function seo(SeoMeta $seo): array
    {
        return [
            'title' => $seo->title,
            'description' => $seo->description,
            'canonical' => $seo->canonical,
            'noindex' => $seo->noindex,
            'og_type' => $seo->type,
            'og_locale' => $seo->ogLocale(),
            'image' => Api::mediaLinks($seo->image),
            'alternates' => $seo->hreflangs(),
            'prev' => $seo->prev,
            'next' => $seo->next,
            'json_ld' => json_decode((string) Api::mediaLinks(json_encode(array_values($seo->jsonLd), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), true),
        ];
    }

    /** @return array<string, array{id: int, path: string, url: string}> The published translations, by language. */
    private static function translations(Page|Entry $content): array
    {
        $list = [];

        foreach ($content->translationSet(publishedOnly: true) as $code => $translation) {
            if ($translation->id === $content->id) {
                continue;
            }

            if ($translation instanceof Entry) {
                $translation->setRelation('contentType', $content->contentType);
            }

            $list[$code] = Languages::in($code, fn () => ['id' => $translation->id, 'path' => $translation->path(), 'url' => $translation->url()]);
        }

        return $list;
    }

    /** "/media/a.jpg" → "https://example.com/media/a.jpg". */
    public static function absolute(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        return Api::mediaLinks(str_starts_with($url, '/') && ! str_starts_with($url, '//') ? url($url) : $url);
    }
}
