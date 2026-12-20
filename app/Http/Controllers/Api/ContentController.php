<?php

namespace App\Http\Controllers\Api;

use App\Api\Api;
use App\Api\OpenApi;
use App\Api\Present;
use App\Content\EntrySeo;
use App\Http\Controllers\Controller;
use App\Languages\Language;
use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Form;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Seo\SeoMeta;
use App\Theme\ThemeSettings;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The headless API, read-only: the site's published content as JSON, for a
 * front end built with Nuxt, Next, Astro, SvelteKit, an app … See docs/API.md.
 *
 * The language is ?lang=<code> (the main one by default). Lists are paged
 * with ?page= and ?per_page=. ApiAccess has checked the key.
 */
class ContentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $base = Api::baseUrl();

        return $this->json([
            'name' => SeoMeta::siteName(),
            'zeems' => config('zeems.version'),
            'api' => Api::VERSION,
            'endpoints' => [
                'site' => $base.'/site',
                'navigation' => $base.'/navigation',
                'pages' => $base.'/pages',
                'content_types' => $base.'/content-types',
                'content' => $base.'/content/{content_type}',
                'route' => $base.'/route?path=/about',
                'search' => $base.'/search?q=…',
                'media' => $base.'/media',
                'forms' => $base.'/forms/{handle}',
                'openapi' => $base.'/openapi.json',
            ],
        ]);
    }

    public function site(): JsonResponse
    {
        $settings = app(ThemeSettings::class);

        return $this->json(['data' => [
            'name' => SeoMeta::siteName(),
            'tagline' => SeoMeta::tagline(),
            'url' => Languages::current()->url('/'),
            'locale' => Languages::currentCode(),
            'languages' => array_values(array_map(fn (Language $l) => Present::language($l), Languages::published())),
            'logo' => ($logo = $settings->logo()) ? ['url' => Api::mediaLinks($logo['url'])] + $logo : null,
            'icon' => ($icon = $settings->icon()) ? ['url' => Api::mediaLinks($icon['url'])] + $icon : null,
            'seo' => Present::seo(SeoMeta::forHome()),
        ]]);
    }

    /** The site's menu, as the theme shows it: the pages, then the content types with an archive. */
    public function navigation(Request $request): JsonResponse
    {
        $pages = $this->visible(Page::query()->inLanguage(), $request)
            ->orderByDesc('is_home')->orderBy('title')->limit(8)->get();

        $items = $pages->map(fn (Page $page) => ['type' => 'page', 'id' => $page->id, 'title' => $page->title, 'path' => $page->path(), 'url' => $page->url()])->all();

        foreach (ContentType::cached() as $type) {
            if ($type->hasArchive()) {
                $items[] = ['type' => 'archive', 'content_type' => $type->handle, 'title' => $type->name_plural, 'path' => $type->path(), 'url' => $type->url()];
            }
        }

        return $this->json(['data' => array_values($items)]);
    }

    public function pages(Request $request): JsonResponse
    {
        $query = $this->visible(Page::query()->inLanguage(), $request)->orderByDesc('is_home')->orderBy('title');

        return $this->paged($query->paginate($this->perPage($request)), fn (Page $page) => Present::pageSummary($page));
    }

    public function page(Request $request, int $id): JsonResponse
    {
        $page = $this->visible(Page::query(), $request)->find($id);

        return $page ? $this->json(['data' => Present::page($page, $this->withHtml($request))]) : $this->notFound();
    }

    public function contentTypes(): JsonResponse
    {
        return $this->json(['data' => array_values(array_map(fn (ContentType $t) => Present::contentType($t), ContentType::cached()))]);
    }

    public function contentType(string $handle): JsonResponse
    {
        $type = $this->type($handle);

        return $type ? $this->json(['data' => Present::contentType($type)]) : $this->notFound();
    }

    /**
     * Entries of a type, in its own order. Filters: ?filter[<field>]=<value>
     * for a field's exact value (a category's or tag's slug works too).
     */
    public function entries(Request $request, string $handle): JsonResponse
    {
        $type = $this->type($handle);

        if (! $type) {
            return $this->notFound();
        }

        $query = $this->preview($request)
            ? $type->entries()->inLanguage($type->contentLocale())->latest('updated_at')
            : $type->listed();

        foreach ((array) $request->query('filter', []) as $key => $value) {
            $field = $type->field((string) $key);

            if (! $field || ! is_scalar($value)) {
                return $this->error('bad_filter', __('api.errors.bad_filter', ['field' => $key]), 422);
            }

            if ($field->hasTerms() && ($term = $type->termQuery($field, (string) $value))) {
                $ids = $term['query']->pluck('id');
                $query->whereIn('id', $ids);
            } elseif ($field->type === 'checkbox') {
                $query->where('fields->'.$field->key, filter_var($value, FILTER_VALIDATE_BOOLEAN));
            } elseif (in_array($field->type, ['tags'], true) || ($field->type === 'entry' && $field->multiple)) {
                $query->whereJsonContains('fields->'.$field->key, $field->type === 'entry' ? (int) $value : (string) $value);
            } else {
                $query->where('fields->'.$field->key, $field->type === 'entry' || $field->type === 'number' ? $value + 0 : (string) $value);
            }
        }

        $paginator = $query->with(['contentType', 'author'])->paginate($this->perPage($request, $type->perPage()));

        return $this->paged($paginator, fn (Entry $entry) => Present::entrySummary($entry->setRelation('contentType', $type)), [
            'content_type' => $type->handle,
        ]);
    }

    /** One entry, by id or by slug (in the language asked for). */
    public function entry(Request $request, string $handle, string $entry): JsonResponse
    {
        $type = $this->type($handle);

        if (! $type) {
            return $this->notFound();
        }

        $query = $this->visible($type->entries(), $request);
        $found = ctype_digit($entry)
            ? $query->find((int) $entry)
            : $query->inLanguage($type->contentLocale())->where('slug', strtolower($entry))->first();

        return $found
            ? $this->json(['data' => Present::entry($found->setRelation('contentType', $type), $this->withHtml($request))])
            : $this->notFound();
    }

    /**
     * What is at an address on the site: a page, an entry, an archive, a
     * redirect or nothing. The router of a front end that mirrors the site:
     * ?path=/en/events/spring-concert (or a full address, for languages on
     * their own domains).
     */
    public function route(Request $request): JsonResponse
    {
        $requested = (string) $request->query('path', '/');
        $host = parse_url($requested, PHP_URL_HOST);
        $path = '/'.trim((string) (parse_url($requested, PHP_URL_PATH) ?? '/'), '/');

        [$language, $slug] = ($own = $host ? Languages::forHost($host) : null)
            ? [$own, trim($path, '/')]
            : Languages::split($path);

        if (! $language->published && ! $this->preview($request)) {
            return $this->notFound();
        }

        Languages::use($language);
        $slug = strtolower($slug);
        $html = $this->withHtml($request);

        if ($slug === '') {
            $home = $this->visible(Page::query()->inLanguage(), $request)->where('is_home', true)->first();

            return $home
                ? $this->json(['type' => 'page', 'data' => Present::page($home, $html)])
                : $this->json(['type' => 'home', 'data' => ['seo' => Present::seo(SeoMeta::forHome())]]);
        }

        if ($page = $this->visible(Page::query()->inLanguage(), $request)->where('slug', $slug)->first()) {
            return $this->json(['type' => 'page', 'data' => Present::page($page, $html)]);
        }

        if ($found = $this->contentAt($request, $slug)) {
            return $this->json($found);
        }

        if ($redirect = Redirect::findFor($path)) {
            return $this->json(['type' => 'redirect', 'data' => ['to' => $redirect->to_path, 'status' => (int) $redirect->status_code]]);
        }

        return $this->notFound();
    }

    /** @return array<string, mixed>|null An entry or an archive under a content type's prefix. */
    private function contentAt(Request $request, string $slug): ?array
    {
        $segments = explode('/', $slug);
        $type = ContentType::forPrefix($segments[0]);

        if (! $type) {
            return null;
        }

        $number = fn (int $at) => isset($segments[$at]) && $segments[$at - 1] === 'page' && ctype_digit($segments[$at]) && (int) $segments[$at] > 1 ? (int) $segments[$at] : null;

        if (count($segments) === 2 && $segments[1] !== 'feed.xml') {
            $entry = $this->visible($type->entries(), $request)->inLanguage($type->contentLocale())->where('slug', $segments[1])->first();

            return $entry ? ['type' => 'entry', 'data' => Present::entry($entry->setRelation('contentType', $type), $this->withHtml($request))] : null;
        }

        [$query, $term, $page] = match (true) {
            count($segments) === 1 && $type->hasArchive() => [$type->listed(), null, 1],
            count($segments) === 3 && $number(2) !== null && $type->hasArchive() => [$type->listed(), null, $number(2)],
            count($segments) === 3 && ($field = $type->termField($segments[1])) !== null => [$type->termQuery($field, $segments[2])['query'] ?? null, $type->termQuery($field, $segments[2])['label'] ?? null, 1],
            count($segments) === 5 && $number(4) !== null && ($field = $type->termField($segments[1])) !== null => [$type->termQuery($field, $segments[2])['query'] ?? null, $type->termQuery($field, $segments[2])['label'] ?? null, $number(4)],
            default => [null, null, 1],
        };

        if (! $query) {
            return null;
        }

        $paginator = $query->with(['contentType', 'author'])->paginate($type->perPage(), ['*'], 'page', $page);

        if ($page > $paginator->lastPage() || ($term !== null && $paginator->total() === 0)) {
            return null;
        }

        $seo = EntrySeo::forArchive($type, $page, $paginator->items(), $term);

        return [
            'type' => 'archive',
            'data' => [
                'content_type' => Present::contentType($type),
                'term' => $term,
                'entries' => array_map(fn (Entry $e) => Present::entrySummary($e->setRelation('contentType', $type)), $paginator->items()),
                'seo' => Present::seo($seo),
            ],
            'meta' => $this->meta($paginator),
        ];
    }

    /** Pages and entries with words in their title or text. ?q=, at least two characters. */
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2 || mb_strlen($q) > 100) {
            return $this->error('bad_query', __('api.errors.bad_query'), 422);
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $limit = min(50, $this->perPage($request, 20));
        $match = fn ($query, array $columns) => $query->where(function ($w) use ($columns, $like) {
            foreach ($columns as $column) {
                $w->orWhere($column, 'like', $like);
            }
        });

        $pages = $match($this->visible(Page::query()->inLanguage(), $request), ['title', 'meta_description', 'blocks'])
            ->limit($limit)->get()->map(fn (Page $p) => Present::pageSummary($p));

        $entries = collect();
        foreach (ContentType::cached() as $type) {
            $entries = $entries->merge($match($this->visible($type->entries()->inLanguage($type->contentLocale()), $request), ['title', 'meta_description', 'fields', 'blocks'])
                ->limit($limit)->get()->map(fn (Entry $e) => Present::entrySummary($e->setRelation('contentType', $type))));
        }

        // Title matches first.
        $results = $pages->merge($entries)
            ->sortByDesc(fn ($item) => mb_stripos($item['title'], $q) !== false)
            ->take($limit)->values()->all();

        return $this->json(['data' => $results, 'meta' => ['query' => $q, 'count' => count($results)]]);
    }

    public function mediaIndex(Request $request): JsonResponse
    {
        $query = Media::query()->latest('id')
            ->when($request->query('type') === 'images', fn ($q) => $q->images());

        return $this->paged($query->paginate($this->perPage($request)), fn (Media $m) => Present::media($m));
    }

    public function media(int $id): JsonResponse
    {
        $media = Media::query()->find($id);

        return $media ? $this->json(['data' => Present::media($media)]) : $this->notFound();
    }

    public function form(string $handle): JsonResponse
    {
        $form = Form::query()->where('handle', $handle)->first();

        return $form ? $this->json(['data' => Present::form($form)]) : $this->notFound();
    }

    public function openapi(): JsonResponse
    {
        return $this->json(OpenApi::document());
    }

    /** Published only, unless a person who may edit every page previews. */
    private function visible(Builder|\Illuminate\Database\Eloquent\Relations\Relation $query, Request $request)
    {
        return $this->preview($request) ? $query : $query->published();
    }

    private function preview(Request $request): bool
    {
        return (bool) $request->attributes->get('api.preview', false);
    }

    private function withHtml(Request $request): bool
    {
        return $request->query('html') === null || filter_var($request->query('html'), FILTER_VALIDATE_BOOLEAN);
    }

    private function type(string $handle): ?ContentType
    {
        foreach (ContentType::cached() as $type) {
            if ($type->handle === $handle) {
                return $type;
            }
        }

        return null;
    }

    private function perPage(Request $request, int $default = 20): int
    {
        return max(1, min((int) config('zeems.api.max_per_page', 100), (int) ($request->query('per_page') ?: $default)));
    }

    /** @param  array<string, mixed>  $meta */
    private function paged(LengthAwarePaginator $paginator, callable $map, array $meta = []): JsonResponse
    {
        // Links to the next page point at the API, also when other links point at the front end.
        $paginator->withPath(Api::baseUrl().substr('/'.request()->path(), strlen('/api/'.Api::VERSION)))->appends(request()->query());

        return $this->json([
            'data' => array_map($map, $paginator->items()),
            'meta' => $meta + $this->meta($paginator),
            'links' => ['prev' => $paginator->previousPageUrl(), 'next' => $paginator->nextPageUrl()],
        ]);
    }

    /** @return array<string, int> */
    private function meta(LengthAwarePaginator $paginator): array
    {
        return [
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    private function notFound(): JsonResponse
    {
        return $this->error('not_found', __('api.errors.not_found'), 404);
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }

    /** @param  array<string, mixed>  $data */
    private function json(array $data): JsonResponse
    {
        return response()->json($data, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
