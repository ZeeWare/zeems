<?php

namespace App\Api;

use App\Content\Field;
use App\Languages\Languages;
use App\Models\ContentType;
use App\Seo\SeoMeta;

/**
 * An OpenAPI 3.1 description of the API, with a schema for the fields of
 * each content type: /api/v1/openapi.json. Tools such as openapi-typescript
 * turn it into types for the front end.
 */
final class OpenApi
{
    /** @return array<string, mixed> */
    public static function document(): array
    {
        $schemas = self::baseSchemas();
        $paths = self::basePaths();

        foreach (ContentType::cached() as $type) {
            $name = 'Entry_'.str_replace('-', '_', $type->handle);
            $properties = [];
            $required = [];

            foreach ($type->fieldList() as $field) {
                $properties[$field->key] = self::fieldSchema($field);
                if ($field->required) {
                    $required[] = $field->key;
                }
            }

            $schemas[$name] = [
                'allOf' => [
                    ['$ref' => '#/components/schemas/EntrySummary'],
                    ['type' => 'object', 'properties' => ['fields' => array_filter([
                        'type' => 'object',
                        'properties' => $properties ?: new \stdClass,
                        'required' => $required ?: null,
                    ])]],
                ],
                'description' => $type->name_plural,
            ];
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => SeoMeta::siteName().' – ZeeMS API',
                'version' => Api::VERSION,
                'description' => 'Published content of the site as JSON. Languages: '.implode(', ', array_keys(Languages::published())).'.',
            ],
            'servers' => [['url' => Api::baseUrl()]],
            'security' => Api::isPublic() ? [new \stdClass, ['key' => []]] : [['key' => []]],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => ['key' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'An API key (zapi_…) from Settings → Headless API.']],
                'parameters' => [
                    'lang' => ['name' => 'lang', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => array_keys(Languages::published())], 'description' => 'The language. Default: the main one.'],
                    'page' => ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]],
                    'per_page' => ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => (int) config('zeems.api.max_per_page', 100)]],
                    'html' => ['name' => 'html', 'in' => 'query', 'schema' => ['type' => 'boolean', 'default' => true], 'description' => 'Include the content rendered as HTML.'],
                ],
                'responses' => ['NotFound' => ['description' => 'Not found', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]]],
                'schemas' => $schemas,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function fieldSchema(Field $field): array
    {
        $schema = $field->jsonSchema();
        unset($schema['description']);

        return ['title' => $field->label] + $schema;
    }

    /** @return array<string, mixed> */
    private static function basePaths(): array
    {
        $get = fn (string $summary, string $schema, array $params = [], bool $list = false) => ['get' => [
            'summary' => $summary,
            'parameters' => array_map(fn ($p) => is_string($p) ? ['$ref' => '#/components/parameters/'.$p] : $p, $params),
            'responses' => [
                '200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => $list
                    ? ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/'.$schema]], 'meta' => ['$ref' => '#/components/schemas/Meta']]]
                    : ['type' => 'object', 'properties' => ['data' => ['$ref' => '#/components/schemas/'.$schema]]]]]],
                '404' => ['$ref' => '#/components/responses/NotFound'],
            ],
        ]];
        $path = fn (string $name, string $description) => ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string'], 'description' => $description];

        return [
            '/site' => $get('The site: name, languages, logo', 'Site', ['lang']),
            '/navigation' => $get('The menu', 'NavItem', ['lang'], true),
            '/pages' => $get('Published pages', 'PageSummary', ['lang', 'page', 'per_page'], true),
            '/pages/{id}' => $get('A page with blocks, HTML and SEO', 'Page', [$path('id', 'The page id'), 'html']),
            '/content-types' => $get('Content types and their fields', 'ContentType', [], true),
            '/content-types/{handle}' => $get('A content type', 'ContentType', [$path('handle', 'e.g. "events"')]),
            '/content/{handle}' => $get('Entries of a content type, in its order', 'EntrySummary', [
                $path('handle', 'e.g. "events"'), 'lang', 'page', 'per_page',
                ['name' => 'filter', 'in' => 'query', 'style' => 'deepObject', 'explode' => true, 'schema' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']], 'description' => 'filter[<field>]=<value>: a field\'s value, or a category\'s or tag\'s slug.'],
            ], true),
            '/content/{handle}/{entry}' => $get('An entry, by id or slug', 'Entry', [$path('handle', 'e.g. "events"'), $path('entry', 'An id, or a slug in the language asked for'), 'lang', 'html']),
            '/route' => ['get' => [
                'summary' => 'What is at an address: a page, an entry, an archive or a redirect',
                'parameters' => [['name' => 'path', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string'], 'description' => 'e.g. /en/events/spring-concert'], ['$ref' => '#/components/parameters/html']],
                'responses' => [
                    '200' => ['description' => 'Found', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => [
                        'type' => ['type' => 'string', 'enum' => ['page', 'entry', 'archive', 'home', 'redirect']],
                        'data' => ['type' => 'object'],
                    ]]]]],
                    '404' => ['$ref' => '#/components/responses/NotFound'],
                ],
            ]],
            '/search' => $get('Pages and entries with these words', 'EntrySummary', [['name' => 'q', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'minLength' => 2]], 'lang', 'per_page'], true),
            '/media' => $get('The media library', 'Media', ['page', 'per_page'], true),
            '/media/{id}' => $get('A file', 'Media', [$path('id', 'The file id')]),
            '/forms/{handle}' => $get('A form\'s fields, to draw it', 'Form', [$path('handle', 'e.g. "contact"')]) + ['post' => [
                'summary' => 'Send a form: the fields by key, as JSON or form data',
                'parameters' => [$path('handle', 'e.g. "contact"')],
                'requestBody' => ['content' => ['application/json' => ['schema' => ['type' => 'object', 'additionalProperties' => true]]]],
                'responses' => [
                    '200' => ['description' => 'Sent', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean'], 'message' => ['type' => 'string'], 'redirect' => ['type' => 'string']]]]]],
                    '422' => ['description' => 'What to fix', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean'], 'message' => ['type' => 'string'], 'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]]]]]],
                ],
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private static function baseSchemas(): array
    {
        $string = ['type' => 'string'];
        $nullable = ['type' => ['string', 'null']];
        $date = ['type' => ['string', 'null'], 'format' => 'date-time'];
        $common = [
            'id' => ['type' => 'integer'], 'title' => $string, 'slug' => $string, 'path' => $string, 'url' => $string,
            'locale' => $string, 'status' => $string, 'excerpt' => $string, 'image' => $nullable,
            'published_at' => $date, 'updated_at' => $date,
        ];
        $full = [
            'blocks' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => $string, 'type' => $string, 'data' => ['type' => 'object']]]],
            'html' => $string,
            'seo' => ['$ref' => '#/components/schemas/Seo'],
            'translations' => ['type' => 'object', 'additionalProperties' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'path' => $string, 'url' => $string]]],
        ];

        return [
            'Meta' => ['type' => 'object', 'properties' => ['page' => ['type' => 'integer'], 'per_page' => ['type' => 'integer'], 'total' => ['type' => 'integer'], 'last_page' => ['type' => 'integer']]],
            'Site' => ['type' => 'object', 'properties' => ['name' => $string, 'tagline' => $nullable, 'url' => $string, 'locale' => $string, 'languages' => ['type' => 'array', 'items' => ['type' => 'object']], 'seo' => ['$ref' => '#/components/schemas/Seo']]],
            'NavItem' => ['type' => 'object', 'properties' => ['type' => ['type' => 'string', 'enum' => ['page', 'archive']], 'title' => $string, 'path' => $string, 'url' => $string]],
            'PageSummary' => ['type' => 'object', 'properties' => $common + ['type' => ['const' => 'page'], 'is_home' => ['type' => 'boolean']]],
            'Page' => ['type' => 'object', 'properties' => $common + ['type' => ['const' => 'page'], 'is_home' => ['type' => 'boolean']] + $full],
            'EntrySummary' => ['type' => 'object', 'properties' => $common + ['type' => ['const' => 'entry'], 'content_type' => $string, 'fields' => ['type' => 'object']]],
            'Entry' => ['type' => 'object', 'properties' => $common + ['type' => ['const' => 'entry'], 'content_type' => $string, 'fields' => ['type' => 'object'], 'display' => ['type' => 'object', 'additionalProperties' => $string], 'relations' => ['type' => 'object']] + $full],
            'ContentType' => ['type' => 'object', 'properties' => ['handle' => $string, 'name' => $string, 'name_plural' => $string, 'path' => $nullable, 'fields' => ['type' => 'array', 'items' => ['type' => 'object']]]],
            'Media' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'url' => $string, 'mime_type' => $string, 'width' => ['type' => ['integer', 'null']], 'height' => ['type' => ['integer', 'null']], 'alt' => $nullable, 'variants' => ['type' => 'array', 'items' => ['type' => 'object']]]],
            'Form' => ['type' => 'object', 'properties' => ['handle' => $string, 'name' => $string, 'action' => $string, 'honeypot' => $string, 'fields' => ['type' => 'array', 'items' => ['type' => 'object']]]],
            'Seo' => ['type' => 'object', 'properties' => [
                'title' => $string, 'description' => $nullable, 'canonical' => $nullable, 'noindex' => ['type' => 'boolean'],
                'og_type' => $string, 'og_locale' => $string, 'image' => $nullable,
                'alternates' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['hreflang' => $string, 'url' => $string]]],
                'json_ld' => ['type' => 'array', 'items' => ['type' => 'object']],
            ]],
            'Error' => ['type' => 'object', 'properties' => ['error' => ['type' => 'object', 'properties' => ['code' => $string, 'message' => $string]]]],
        ];
    }
}
