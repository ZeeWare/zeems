<?php

namespace App\Content;

use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Setting;
use App\Seo\SeoMeta;

/**
 * Search engine data for entries and archives: titles, descriptions, and
 * schema.org built from the type's schema type and the fields mapped to
 * schema.org properties.
 */
final class EntrySeo
{
    /** Article-like types get a headline, dates and an author. */
    private const ARTICLES = ['Article', 'BlogPosting', 'NewsArticle'];

    public static function forEntry(Entry $entry): SeoMeta
    {
        $type = $entry->contentType;
        $site = SeoMeta::siteName();
        $description = $entry->meta_description ?: $entry->excerpt();
        $image = $entry->og_image ?: (($src = $entry->image()) ? (str_starts_with($src, '/') ? url($src) : $src) : null);

        $jsonLd = array_values(array_filter([self::item($entry, $description, $image), self::breadcrumbs($type, $entry)]));
        array_push($jsonLd, ...$entry->blocksJsonLd());

        return new SeoMeta(
            title: $entry->meta_title ?: "{$entry->title} – $site",
            description: $description ?: null,
            canonical: $entry->canonical_url ?: $entry->url(),
            noindex: $entry->noindex || ! $entry->isPublished(),
            type: 'article',
            image: $image,
            jsonLd: $jsonLd,
        );
    }

    /** @param  iterable<Entry>  $entries */
    public static function forArchive(ContentType $type, int $page, iterable $entries): SeoMeta
    {
        $site = SeoMeta::siteName();
        $title = $type->name_plural.($page > 1 ? ' – '.__('front.archive.page', ['page' => $page]) : '');

        $seo = new SeoMeta(
            title: "$title – $site",
            canonical: $type->url($page),
            jsonLd: [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => $type->name_plural,
                    'url' => $type->url($page),
                    'inLanguage' => app()->getLocale(),
                    'isPartOf' => ['@type' => 'WebSite', 'name' => $site, 'url' => url('/')],
                    'mainEntity' => [
                        '@type' => 'ItemList',
                        'itemListElement' => collect($entries)->values()->map(fn (Entry $e, $i) => [
                            '@type' => 'ListItem', 'position' => $i + 1, 'url' => $e->url(), 'name' => $e->title,
                        ])->all(),
                    ],
                ],
                self::breadcrumbs($type),
            ],
        );

        return $seo;
    }

    /** The entry as one schema.org item, or null when the type has none. */
    public static function item(Entry $entry, ?string $description = null, ?string $image = null): ?array
    {
        $schemaType = $entry->contentType->setting('schema_type');

        if (! in_array($schemaType, ContentType::SCHEMA_TYPES, true)) {
            return null;
        }

        $item = [
            '@context' => 'https://schema.org',
            '@type' => $schemaType,
            'name' => $entry->title,
            'url' => $entry->url(),
            'description' => $description ?: null,
            'image' => $image,
        ];

        if (in_array($schemaType, self::ARTICLES, true)) {
            $item += [
                'headline' => mb_substr($entry->title, 0, 110),
                'datePublished' => $entry->published_at?->toIso8601String(),
                'dateModified' => $entry->updated_at?->toIso8601String(),
                'author' => $entry->author ? ['@type' => 'Person', 'name' => $entry->author->name] : ['@type' => 'Organization', 'name' => SeoMeta::siteName()],
                'publisher' => ['@type' => 'Organization', 'name' => SeoMeta::siteName(), 'url' => url('/')],
                'mainEntityOfPage' => $entry->url(),
            ];
        }

        $offer = [];

        foreach ($entry->contentType->fieldList() as $field) {
            $value = $field->schemaValue($entry->field($field->key));

            if ($field->schema === null || $value === null) {
                continue;
            }

            match ($field->schema) {
                'price' => $offer['price'] = $value,
                'priceCurrency' => $offer['priceCurrency'] = strtoupper((string) $value),
                'availability' => $offer['availability'] = 'https://schema.org/'.$entry->field($field->key),
                'location' => $item['location'] = ['@type' => 'Place', 'name' => $value, 'address' => $value],
                'brand' => $item['brand'] = ['@type' => 'Brand', 'name' => $value],
                'sourceOrganization' => $item['sourceOrganization'] = ['@type' => 'Organization', 'name' => $value],
                default => $item[$field->schema] = $value,
            };
        }

        if ($offer !== []) {
            $offer += ['priceCurrency' => strtoupper((string) Setting::get('site.currency', 'SEK'))];
            $item['offers'] = ['@type' => 'Offer', 'url' => $entry->url()] + $offer;
        }

        return array_filter($item, fn ($value) => $value !== null && $value !== '');
    }

    private static function breadcrumbs(ContentType $type, ?Entry $entry = null): array
    {
        $items = [['@type' => 'ListItem', 'position' => 1, 'name' => SeoMeta::siteName(), 'item' => url('/')]];

        if ($type->hasArchive() || ! $entry) {
            $items[] = ['@type' => 'ListItem', 'position' => 2, 'name' => $type->name_plural, 'item' => $type->url()];
        }

        if ($entry) {
            $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'name' => $entry->title, 'item' => $entry->url()];
        }

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }
}
