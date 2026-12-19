<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Permission;
use App\Blocks\BlockRegistry;
use App\Blocks\BlockRenderer;
use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\Page;
use App\Seo\SeoMeta;
use App\Theme\ThemeManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PageController extends Controller
{
    public function index(Request $request): View
    {
        $filter = in_array($request->query('filter'), ['mine', 'review', 'drafts'], true) ? $request->query('filter') : '';
        $user = $request->user();

        $pages = Page::query()
            ->with('author')
            ->when($filter === 'mine', fn ($q) => $q->where('author_id', $user->id))
            ->when($filter === 'review', fn ($q) => $q->where('status', Page::STATUS_REVIEW))
            ->when($filter === 'drafts', fn ($q) => $q->where('status', Page::STATUS_DRAFT))
            ->orderByDesc('is_home')
            ->orderByDesc('updated_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.pages.index', [
            'pages' => $pages,
            'filter' => $filter,
            'filters' => [
                '' => null,
                'mine' => null,
                'review' => Page::query()->where('status', Page::STATUS_REVIEW)->count(),
                'drafts' => null,
            ],
        ]);
    }

    public function create(): View
    {
        return $this->form(new Page([
            'status' => Page::STATUS_DRAFT,
            'blocks' => [['id' => 'first', 'type' => 'text', 'data' => ['markdown' => '']]],
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $page = Page::create($this->validated($request) + ['author_id' => $request->user()->id]);

        return redirect()->route('admin.pages.edit', $page)->with('status', $page->status === Page::STATUS_REVIEW
            ? __('admin.pages.sent_for_review')
            : __('admin.pages.saved'));
    }

    public function edit(Page $page): View
    {
        $this->authorize('update', $page);

        return $this->form($page);
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        $this->authorize('update', $page);

        $wasInReview = $page->status === Page::STATUS_REVIEW;
        $page->update($this->validated($request, $page));

        $message = match (true) {
            $page->status === Page::STATUS_REVIEW && ! $wasInReview => __('admin.pages.sent_for_review'),
            default => __('admin.pages.saved'),
        };

        // An author's page leaves their hands once published: back to the list.
        return $request->user()->can('update', $page)
            ? redirect()->route('admin.pages.edit', $page)->with('status', $message)
            : redirect()->route('admin.pages.index')->with('status', $message);
    }

    public function destroy(Page $page): RedirectResponse
    {
        $this->authorize('delete', $page);

        $page->delete();

        return redirect()->route('admin.pages.index')->with('status', __('admin.pages.deleted'));
    }

    /**
     * Renders the page as it would look with the editor's unsaved changes,
     * in the active theme. Nothing is stored.
     */
    public function preview(Request $request, ThemeManager $themes, BlockRenderer $blocks): Response
    {
        $page = new Page([
            'title' => (string) $request->input('title', ''),
            'slug' => (string) $request->input('slug', ''),
            'blocks' => $blocks->sanitize($request->input('blocks'), lenient: true),
            'status' => $request->input('status') === Page::STATUS_PUBLISHED ? Page::STATUS_PUBLISHED : Page::STATUS_DRAFT,
            'is_home' => $request->boolean('is_home'),
            'meta_title' => $request->input('meta_title'),
            'meta_description' => $request->input('meta_description'),
        ]);

        $themes->activate();

        return response()
            ->view($page->is_home ? 'theme::home' : 'theme::page', [
                'page' => $page,
                'seo' => SeoMeta::forPage($page),
                'preview' => true,
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store');
    }

    private function form(Page $page): View
    {
        $old = old('blocks');
        $blocks = $old !== null ? (json_decode((string) $old, true) ?: []) : ($page->blocks ?? []);

        // Alt text from the library, shown as a hint in image blocks.
        $sources = collect($blocks)->where('type', 'image')->pluck('data.src')->filter()->all();
        $prefix = '/'.config('zeems.media.url_prefix').'/';
        $libraryAlt = Media::query()
            ->whereIn('path', array_map(fn ($src) => substr((string) $src, strlen($prefix)), $sources))
            ->get(['path', 'alt'])
            ->mapWithKeys(fn (Media $m) => [$m->relativeUrl() => (string) $m->alt]);

        return view('admin.pages.form', [
            'page' => $page,
            'statuses' => $this->allowedStatuses(),
            'blocks' => array_values($blocks),
            'blockTypes' => app(BlockRegistry::class)->editorSchema(),
            'libraryAlt' => $libraryAlt,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Page $page = null): array
    {
        $request->merge([
            'slug' => $request->filled('slug')
                ? strtolower(trim((string) $request->input('slug'), '/ '))
                : Page::uniqueSlug((string) $request->input('title'), $page?->id),
        ]);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'required', 'string', 'max:190', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn(Page::RESERVED_SLUGS),
                Rule::unique('pages', 'slug')->ignore($page?->id),
            ],
            'blocks' => ['nullable', 'string'],
            'status' => ['required', Rule::in($this->allowedStatuses())],
            'published_at' => ['nullable', 'date'],
            'is_home' => ['boolean'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'url', 'max:255'],
            'noindex' => ['boolean'],
            'og_image' => ['nullable', 'url', 'max:255'],
        ]);

        if (array_key_exists('blocks', $data)) {
            $data['blocks'] = app(BlockRenderer::class)->sanitize($data['blocks']);
        }

        $data['is_home'] = $request->boolean('is_home');
        $data['noindex'] = $request->boolean('noindex');

        // Without the right to publish, what decides when and where a page
        // goes live stays as it was: the editor sets it when publishing.
        if ($request->user()->cannot(Permission::PAGES_PUBLISH)) {
            $data['is_home'] = (bool) $page?->is_home;
            $data['published_at'] = $page?->published_at;

            if ($page && $page->slug !== $data['slug'] && $page->is_home) {
                $data['slug'] = $page->slug;
            }
        }

        return $data;
    }

    /** @return list<string> */
    private function allowedStatuses(): array
    {
        return request()->user()->can(Permission::PAGES_PUBLISH)
            ? [Page::STATUS_DRAFT, Page::STATUS_REVIEW, Page::STATUS_PUBLISHED]
            : [Page::STATUS_DRAFT, Page::STATUS_REVIEW];
    }
}
