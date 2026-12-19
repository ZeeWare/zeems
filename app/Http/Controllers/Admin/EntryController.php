<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\BlockRegistry;
use App\Blocks\BlockRenderer;
use App\Content\EntryInput;
use App\Content\EntrySeo;
use App\Http\Controllers\Controller;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;
use App\Models\Proposal;
use App\Pages\PageInput;
use App\Theme\ThemeManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entries of one content type: list, write, preview and delete, with the
 * same roles and review as pages.
 */
class EntryController extends Controller
{
    public function index(Request $request, ContentType $contentType): View
    {
        $filter = in_array($request->query('filter'), ['mine', 'review', 'drafts'], true) ? $request->query('filter') : '';

        $entries = $contentType->entries()->with('author')
            ->when($filter === 'mine', fn ($q) => $q->where('author_id', $request->user()->id))
            ->when($filter === 'review', fn ($q) => $q->where(fn ($q) => $q->where('status', Page::STATUS_REVIEW)
                ->orWhereIn('id', Proposal::query()->pending()->whereNotNull('entry_id')->select('entry_id'))))
            ->when($filter === 'drafts', fn ($q) => $q->where('status', Page::STATUS_DRAFT))
            ->when($request->query('q'), fn ($q, $term) => $q->where('title', 'like', "%{$term}%"))
            ->orderByDesc('updated_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.entries.index', [
            'contentType' => $contentType,
            'entries' => $entries,
            'filter' => $filter,
            'review' => $contentType->entries()->where(fn ($q) => $q->where('status', Page::STATUS_REVIEW)
                ->orWhereIn('id', Proposal::query()->pending()->whereNotNull('entry_id')->select('entry_id')))->count(),
            'proposed' => Proposal::query()->pending()->whereNotNull('entry_id')->pluck('entry_id')->flip(),
        ]);
    }

    public function create(ContentType $contentType): View
    {
        return $this->form($contentType, new Entry([
            'status' => Page::STATUS_DRAFT,
            'fields' => [],
            'blocks' => [],
        ]));
    }

    public function store(Request $request, ContentType $contentType): RedirectResponse
    {
        $entry = $contentType->entries()->create(
            EntryInput::validate($request->all(), $request->user(), $contentType) + ['author_id' => $request->user()->id],
        );

        return redirect()->route('admin.entries.edit', [$contentType, $entry])->with('status', $entry->status === Page::STATUS_REVIEW
            ? __('admin.pages.sent_for_review')
            : __('admin.content.entry_saved'));
    }

    public function edit(ContentType $contentType, Entry $entry): View
    {
        $this->authorize('update', $entry);

        return $this->form($contentType, $entry);
    }

    public function update(Request $request, ContentType $contentType, Entry $entry): RedirectResponse
    {
        $this->authorize('update', $entry);

        $wasInReview = $entry->status === Page::STATUS_REVIEW;
        $entry->update(EntryInput::validate($request->all(), $request->user(), $contentType, $entry));

        $message = $entry->status === Page::STATUS_REVIEW && ! $wasInReview ? __('admin.pages.sent_for_review') : __('admin.content.entry_saved');

        return $request->user()->can('update', $entry)
            ? redirect()->route('admin.entries.edit', [$contentType, $entry])->with('status', $message)
            : redirect()->route('admin.entries.index', $contentType)->with('status', $message);
    }

    public function destroy(ContentType $contentType, Entry $entry): RedirectResponse
    {
        $this->authorize('delete', $entry);
        $entry->delete();

        return redirect()->route('admin.entries.index', $contentType)->with('status', __('admin.content.entry_deleted'));
    }

    /** The entry as it would look with the editor's unsaved changes. Nothing is stored. */
    public function preview(Request $request, ContentType $contentType, ThemeManager $themes, BlockRenderer $blocks): Response
    {
        $fields = [];
        foreach ($contentType->fieldList() as $field) {
            try {
                $fields[$field->key] = $field->clean($request->input('fields.'.$field->key));
            } catch (\Throwable) {
                $fields[$field->key] = null;
            }
        }

        $entry = new Entry([
            'title' => (string) $request->input('title', ''),
            'slug' => (string) $request->input('slug', '') ?: 'preview',
            'status' => Page::STATUS_DRAFT,
            'fields' => $fields,
            'blocks' => $blocks->sanitize($request->input('blocks'), lenient: true),
            'meta_title' => $request->input('meta_title'),
            'meta_description' => $request->input('meta_description'),
        ]);
        $entry->setRelation('contentType', $contentType);

        $themes->activate();
        $view = \App\Http\Controllers\Front\EntryController::template('entry', $contentType);

        return response()
            ->view($view, ['entry' => $entry, 'type' => $contentType, 'seo' => EntrySeo::forEntry($entry), 'preview' => true])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store');
    }

    private function form(ContentType $type, Entry $entry): View
    {
        $entry->setRelation('contentType', $type);
        $old = old('blocks');

        return view('admin.entries.form', [
            'contentType' => $type,
            'entry' => $entry,
            'statuses' => PageInput::allowedStatuses(request()->user()),
            'blocks' => $old !== null ? (json_decode((string) $old, true) ?: []) : array_values($entry->blocks ?? []),
            'blockTypes' => app(BlockRegistry::class)->editorSchema(),
            'proposals' => $entry->exists ? Proposal::query()->pending()->with(['user', 'entry.contentType'])->where('entry_id', $entry->id)->latest()->get() : collect(),
        ]);
    }
}
