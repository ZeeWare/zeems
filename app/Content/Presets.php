<?php

namespace App\Content;

/**
 * Ready-made content types to start from, with fields and schema.org data
 * filled in. Labels are in the admin's language when the type is created;
 * they can be changed afterwards.
 */
final class Presets
{
    public const HANDLES = ['post', 'event', 'product', 'person', 'reference'];

    /** @return array<string, array{handle: string, name: string, name_plural: string, prefix: string, fields: list<array<string, mixed>>, settings: array<string, mixed>}> */
    public static function all(): array
    {
        $t = fn (string $key) => __('admin.content.presets.'.$key);
        $f = fn (string $key, string $type, string $label, ?string $schema = null, array $extra = []) => array_filter(
            ['key' => $key, 'type' => $type, 'label' => $label, 'schema' => $schema] + $extra,
            fn ($value) => $value !== null,
        );

        return [
            'post' => [
                'handle' => 'post',
                'name' => $t('post.name'),
                'name_plural' => $t('post.plural'),
                'prefix' => $t('post.prefix'),
                'fields' => [
                    $f('summary', 'textarea', $t('post.summary'), 'abstract'),
                    $f('image', 'image', $t('common.image'), 'image'),
                    $f('category', 'select', $t('post.category'), 'articleSection', ['segment' => $t('post.category_segment'), 'options' => [
                        'news' => $t('post.category_news'), 'press' => $t('post.category_press'),
                    ]]),
                    $f('tags', 'tags', $t('post.tags'), 'keywords', ['segment' => $t('post.tags_segment')]),
                ],
                'settings' => ['schema_type' => 'BlogPosting', 'sort_by' => 'published_at', 'sort_direction' => 'desc', 'feed' => true],
            ],
            'event' => [
                'handle' => 'event',
                'name' => $t('event.name'),
                'name_plural' => $t('event.plural'),
                'prefix' => $t('event.prefix'),
                'fields' => [
                    $f('start', 'datetime', $t('event.start'), 'startDate', ['required' => true]),
                    $f('end', 'datetime', $t('event.end'), 'endDate'),
                    $f('location', 'text', $t('event.location'), 'location'),
                    $f('price', 'number', $t('common.price'), 'price'),
                    $f('currency', 'text', $t('common.currency'), 'priceCurrency', ['hint' => $t('common.currency_hint')]),
                    $f('tickets', 'url', $t('event.tickets'), 'url'),
                    $f('program', 'group', $t('event.program'), 'subEvent:Event', ['fields' => [
                        ['key' => 'time', 'type' => 'datetime', 'label' => $t('event.program_time'), 'schema' => 'startDate'],
                        ['key' => 'title', 'type' => 'text', 'label' => $t('event.program_title'), 'schema' => 'name'],
                    ]]),
                    $f('image', 'image', $t('common.image'), 'image'),
                ],
                'settings' => ['schema_type' => 'Event', 'sort_by' => 'start', 'sort_direction' => 'asc', 'hide_past' => true],
            ],
            'product' => [
                'handle' => 'product',
                'name' => $t('product.name'),
                'name_plural' => $t('product.plural'),
                'prefix' => $t('product.prefix'),
                'fields' => [
                    $f('price', 'number', $t('common.price'), 'price', ['required' => true]),
                    $f('currency', 'text', $t('common.currency'), 'priceCurrency', ['hint' => $t('common.currency_hint')]),
                    $f('availability', 'select', $t('product.availability'), 'availability', ['options' => [
                        'InStock' => $t('product.in_stock'), 'OutOfStock' => $t('product.out_of_stock'), 'PreOrder' => $t('product.pre_order'),
                    ]]),
                    $f('sku', 'text', $t('product.sku'), 'sku'),
                    $f('brand', 'text', $t('product.brand'), 'brand'),
                    $f('image', 'image', $t('common.image'), 'image'),
                ],
                'settings' => ['schema_type' => 'Product', 'sort_by' => 'title', 'sort_direction' => 'asc'],
            ],
            'person' => [
                'handle' => 'person',
                'name' => $t('person.name'),
                'name_plural' => $t('person.plural'),
                'prefix' => $t('person.prefix'),
                'fields' => [
                    $f('job_title', 'text', $t('person.job_title'), 'jobTitle'),
                    $f('image', 'image', $t('person.photo'), 'image'),
                    $f('email', 'email', $t('person.email'), 'email'),
                    $f('phone', 'text', $t('person.phone'), 'telephone'),
                ],
                'settings' => ['schema_type' => 'Person', 'sort_by' => 'title', 'sort_direction' => 'asc', 'blocks' => true],
            ],
            'reference' => [
                'handle' => 'reference',
                'name' => $t('reference.name'),
                'name_plural' => $t('reference.plural'),
                'prefix' => $t('reference.prefix'),
                'fields' => [
                    $f('client', 'text', $t('reference.client'), 'sourceOrganization'),
                    $f('quote', 'textarea', $t('reference.quote'), 'abstract'),
                    $f('industry', 'text', $t('reference.industry'), 'genre'),
                    $f('image', 'image', $t('common.image'), 'image'),
                ],
                'settings' => ['schema_type' => 'CreativeWork', 'sort_by' => 'published_at', 'sort_direction' => 'desc'],
            ],
        ];
    }
}
