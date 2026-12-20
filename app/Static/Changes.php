<?php

namespace App\Static;

use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What changed since the last static build, one row per change in
 * static_changes, so the next build renders only what it affects:
 *
 *   full       anything else: the whole site is rendered again
 *   page       {"id": 4}: a published page whose content changed
 *   entry      {"id": 9, "type": 2, "paths": {"sv": "/nyheter/gammal"}}: an entry, and
 *              where it was shown before the change (to remove it there)
 *   media      {"path": "/media/2026/12/a.jpg"}: a file added, changed or removed
 *   redirects  the redirects changed
 *
 * Rows are only added in static mode; switching to it changes the settings,
 * which makes the next build a full one anyway.
 */
final class Changes
{
    /** Page attributes that show anywhere but on the page itself: menus, links, hreflang. */
    private const PAGE_STRUCTURE = ['title', 'slug', 'status', 'is_home', 'published_at', 'locale', 'translation_group'];

    /**
     * A model that appears on the site was saved or deleted. Changes that
     * cannot be seen, such as editing a draft, are not recorded at all.
     */
    public static function model(Model $model, bool $deleted = false): void
    {
        $change = match (true) {
            $model instanceof Page => self::page($model, $deleted),
            $model instanceof Entry => self::entry($model, $deleted),
            $model instanceof Media => ['media', ['path' => $model->relativeUrl()]],
            $model instanceof Redirect => ['redirects', null],
            $model instanceof ContentType => ['full', null],
            default => ['full', null],
        };

        if ($change !== null) {
            StaticSite::contentChanged(...$change);
        }
    }

    /** @return array{0: string, 1: array<string, mixed>|null}|null */
    private static function page(Page $page, bool $deleted): ?array
    {
        $before = self::original($page);
        $wasShown = $before !== null && $before->isPublished();
        $isShown = ! $deleted && $page->isPublished();

        if (! $wasShown && ! $isShown) {
            return null; // A draft, before and after.
        }

        if ($deleted || ! $wasShown || ! $isShown || array_intersect(self::PAGE_STRUCTURE, array_keys($page->getChanges() ?: $page->getDirty())) !== []) {
            return ['full', null];
        }

        return ['page', ['id' => $page->id]];
    }

    /** @return array{0: string, 1: array<string, mixed>}|null */
    private static function entry(Entry $entry, bool $deleted): ?array
    {
        $before = self::original($entry);
        $wasShown = $before !== null && $before->isPublished();
        $isShown = ! $deleted && $entry->isPublished();

        if (! $wasShown && ! $isShown) {
            return null;
        }

        $paths = [];

        // Where it was shown, so a new address or unpublishing removes the old file.
        if ($wasShown && ($type = ContentType::query()->find($before->content_type_id))) {
            $before->setRelation('contentType', $type);

            foreach (Languages::published() as $language) {
                if ($before->locale === $type->contentLocale($language->code)) {
                    try {
                        $paths[$language->code] = Languages::in($language, fn () => $before->path());
                    } catch (Throwable) {
                        // The type has no address in this language: nothing to remove.
                    }
                }
            }
        }

        return ['entry', ['id' => $entry->id, 'type' => $entry->content_type_id ?? $before?->content_type_id, 'paths' => $paths]];
    }

    /** The model as it was before this save, or null when it was just created. */
    private static function original(Model $model): ?Model
    {
        $raw = $model->getRawOriginal();

        if ($raw === []) {
            return null;
        }

        return (clone $model)->setRawAttributes($raw, true)->setRelations([]);
    }

    /** Add a change. Returns false when it could not be stored. */
    public static function record(string $kind, ?array $data = null): bool
    {
        try {
            DB::table('static_changes')->insert([
                'kind' => $kind,
                'data' => $data === null ? null : json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
            ]);

            return true;
        } catch (Throwable) {
            return false; // No table yet, e.g. during an update: the next build will be a full one.
        }
    }

    /**
     * The changes so far, oldest first.
     *
     * @return list<array{id: int, kind: string, data: array<string, mixed>}>|null Null when they cannot be read.
     */
    public static function pending(): ?array
    {
        try {
            return DB::table('static_changes')->orderBy('id')->get()
                ->map(fn ($row) => ['id' => (int) $row->id, 'kind' => (string) $row->kind, 'data' => (array) json_decode((string) $row->data, true)])
                ->all();
        } catch (Throwable) {
            return null;
        }
    }

    public static function exist(): bool
    {
        try {
            return DB::table('static_changes')->exists();
        } catch (Throwable) {
            return false;
        }
    }

    /** Forget the changes a build has taken care of: those up to and including $id. */
    public static function clear(?int $id = null): void
    {
        try {
            $query = DB::table('static_changes');
            if ($id !== null) {
                $query->where('id', '<=', $id);
            }
            $query->delete();
        } catch (Throwable) {
            // Nothing to clear.
        }
    }
}
