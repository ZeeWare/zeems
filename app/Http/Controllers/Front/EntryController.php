<?php

namespace App\Http\Controllers\Front;

use App\Content\EntrySeo;
use App\Http\Controllers\Controller;
use App\Models\ContentType;
use App\Models\Entry;
use App\Support\Viewer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entries of content types on the public site: /<prefix> is the archive,
 * /<prefix>/page/2 its next page, and /<prefix>/<slug> an entry. Called by
 * PageController for the paths it does not know, before redirects.
 */
class EntryController extends Controller
{
    /** The response for a path under a content type's prefix, or null when it is not one. */
    public function resolve(Request $request, string $path): ?Response
    {
        $segments = explode('/', trim($path, '/'));
        $type = ContentType::forPrefix($segments[0]);

        if ($type === null) {
            return null;
        }

        return match (true) {
            count($segments) === 1 && $type->hasArchive() => $this->archive($type, 1, $segments[0]),
            count($segments) === 3 && $segments[1] === 'page' && ctype_digit($segments[2]) && (int) $segments[2] > 1 && $type->hasArchive() => $this->archive($type, (int) $segments[2], $segments[0]),
            count($segments) === 2 => $this->entry($type, $segments[1], $segments[0]),
            default => null,
        };
    }

    private function entry(ContentType $type, string $slug, string $requested): ?Response
    {
        $entry = $type->entries()
            ->when(! Viewer::isStaff(), fn ($q) => $q->published())
            ->where('slug', strtolower($slug))
            ->first();

        if (! $entry) {
            return null;
        }

        $entry->setRelation('contentType', $type);

        // One address per entry, in lower case.
        if ($slug !== $entry->slug || $requested !== $type->prefix) {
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
        if ($requested !== $type->prefix) {
            return redirect($type->path($page), 301);
        }

        $total = (clone $type->listed())->count();
        $lastPage = max(1, (int) ceil($total / $type->perPage()));

        if ($page > $lastPage) {
            return null;
        }

        $entries = $type->listed()->with(['author', 'contentType'])->forPage($page, $type->perPage())->get();
        $seo = EntrySeo::forArchive($type, $page, $entries);
        $seo->prev = $page > 1 ? $type->url($page - 1) : null;
        $seo->next = $page < $lastPage ? $type->url($page + 1) : null;

        return response()->view(self::template('archive', $type), [
            'type' => $type,
            'entries' => $entries,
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
