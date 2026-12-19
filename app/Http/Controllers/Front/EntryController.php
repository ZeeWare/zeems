<?php

namespace App\Http\Controllers\Front;

use App\Content\EntrySeo;
use App\Content\Feed;
use App\Content\Field;
use App\Http\Controllers\Controller;
use App\Models\ContentType;
use App\Support\Viewer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entries of content types on the public site. Under a type's prefix:
 *
 *   /news                    the archive
 *   /news/page/2             its next page
 *   /news/feed.xml           an RSS feed
 *   /news/category/press     the entries with a category or tag (and /page/2 …)
 *   /news/<slug>             an entry
 *
 * Called by PageController for the paths it does not know, before redirects.
 */
class EntryController extends Controller
{
    /**
     * The response for a path under a content type's prefix, or null when it
     * is not one. $path is without the language prefix, $requested the whole
     * path, as asked for.
     */
    public function resolve(Request $request, string $path, ?string $requested = null): ?Response
    {
        $requested = '/'.trim($requested ?? $path, '/');
        $segments = explode('/', trim($path, '/'));
        $type = ContentType::forPrefix($segments[0]);

        if ($type === null) {
            return null;
        }

        $page = fn (int $at) => isset($segments[$at]) && $segments[$at - 1] === 'page' && ctype_digit($segments[$at]) && (int) $segments[$at] > 1 ? (int) $segments[$at] : null;

        return match (true) {
            count($segments) === 1 && $type->hasArchive() => $this->archive($type, 1, $requested),
            count($segments) === 2 && $segments[1] === 'feed.xml' && $type->hasFeed() => $this->feed($type),
            count($segments) === 2 => $this->entry($type, $segments[1], $requested),
            count($segments) === 3 && $page(2) !== null && $type->hasArchive() => $this->archive($type, $page(2), $requested),
            count($segments) === 3 => $this->termArchive($type, $segments[1], $segments[2], 1),
            count($segments) === 5 && $page(4) !== null => $this->termArchive($type, $segments[1], $segments[2], $page(4)),
            default => null,
        };
    }

    private function entry(ContentType $type, string $slug, string $requested): ?Response
    {
        $entry = $type->entries()
            ->inLanguage($type->contentLocale())
            ->when(! Viewer::isStaff(), fn ($q) => $q->published())
            ->where('slug', strtolower($slug))
            ->first();

        if (! $entry) {
            return null;
        }

        $entry->setRelation('contentType', $type);

        // One address per entry, in lower case.
        if ($requested !== $entry->path()) {
            return redirect($entry->path(), 301);
        }

        return response()->view(self::template('entry', $type), [
            'entry' => $entry,
            'type' => $type,
            'seo' => EntrySeo::forEntry($entry),
        ]);
    }

    private function archive(ContentType $type, int $page, string $requested): ?Response
    {
        if ($requested !== $type->path($page)) {
            return redirect($type->path($page), 301);
        }

        return $this->list($type, $type->listed(), $page, null, fn (int $p) => $type->url($p));
    }

    private function termArchive(ContentType $type, string $segment, string $slug, int $page): ?Response
    {
        $field = $type->termField($segment);
        $term = $field ? $type->termQuery($field, $slug) : null;

        if ($term === null) {
            return null;
        }

        return $this->list($type, $term['query'], $page, ['field' => $field, 'slug' => $slug, 'label' => $term['label']],
            fn (int $p) => url($type->termPath($field, $slug, $p)));
    }

    /** @param  array{field: Field, slug: string, label: string}|null  $term */
    private function list(ContentType $type, $query, int $page, ?array $term, callable $url): ?Response
    {
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $type->perPage()));

        if ($page > $lastPage || ($term !== null && $total === 0)) {
            return null;
        }

        $entries = $query->with(['author', 'contentType'])->forPage($page, $type->perPage())->get();
        $seo = EntrySeo::forArchive($type, $page, $entries, $term['label'] ?? null, $url($page));
        $seo->prev = $page > 1 ? $url($page - 1) : null;
        $seo->next = $page < $lastPage ? $url($page + 1) : null;

        return response()->view(self::template('archive', $type), [
            'type' => $type,
            'entries' => $entries,
            'term' => $term,
            'filters' => $this->filters($type),
            'pagination' => [
                'page' => $page,
                'last_page' => $lastPage,
                'total' => $total,
                'prev' => $seo->prev,
                'next' => $seo->next,
            ],
            'seo' => $seo,
        ]);
    }

    /**
     * The category and tag pages of the type, for the archive's filters.
     *
     * @return list<array{field: Field, terms: array<string, array{label: string, url: string}>}>
     */
    private function filters(ContentType $type): array
    {
        $filters = [];

        foreach ($type->fieldList() as $field) {
            if ($terms = $type->terms($field)) {
                $filters[] = ['field' => $field, 'terms' => array_map(
                    fn ($slug, $label) => ['slug' => $slug, 'label' => $label, 'url' => url($type->termPath($field, $slug))],
                    array_keys($terms), $terms,
                )];
            }
        }

        return $filters;
    }

    private function feed(ContentType $type): Response
    {
        return response(Feed::rss($type), 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }

    /** theme::entry-event, then theme::entry, then ZeeMS's own, for themes made before content types. */
    public static function template(string $kind, ContentType $type): string
    {
        foreach (["theme::{$kind}-{$type->handle}", "theme::{$kind}"] as $view) {
            if (View::exists($view)) {
                return $view;
            }
        }

        return "content.{$kind}";
    }
}
