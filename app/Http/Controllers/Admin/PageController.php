<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\BlockRegistry;
use App\Blocks\BlockRenderer;
use App\Http\Controllers\Controller;
use App\Languages\Languages;
use App\Models\Media;
use App\Models\Page;
use App\Models\Proposal;
use App\Pages\PageInput;
use App\Plugins\Hooks;
use App\Seo\SeoMeta;
use App\Theme\ThemeManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PageController extends Controller
{
    public function index(Request $request): View
    {
        $filter = in_array($request->query('filter'), ['mine', 'review', 'drafts'], true) ? $request->query('filter') : '';
        $user = $request->user();
        // With several languages, the list shows one at a time, with a column for each of the others.
        $locale = Languages::isMultilingual() ? self::listLanguage($request) : null;

        $pages = Page::query()
            ->with('author')
            ->when($locale, fn ($q) => $q->where('locale', $locale))
            ->when($filter === 'mine', fn ($q) => $q->where('author_id', $user->id))
            ->when($filter === 'review', fn ($q) => $q->where(fn ($q) => $q->where('status', Page::STATUS_REVIEW)
                ->orWhereIn('id', Proposal::query()->pending()->whereNotNull('page_id')->select('page_id'))))
            ->when($filter === 'drafts', fn ($q) => $q->where('status', Page::STATUS_DRAFT))
            ->orderByDesc('is_home')
            ->orderByDesc('updated_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.pages.index', [
            'pages' => $pages,
            'filter' => $filter,
            'locale' => $locale,
            'languages' => $locale ? Languages::all() : [],
            'translations' => $locale ? Page::translationMap($pages->items()) : [],
            'filters' => [
                '' => null,
                'mine' => null,
                'review' => Page::query()->where('status', Page::STATUS_REVIEW)
                    ->orWhereIn('id', Proposal::query()->pending()->whereNotNull('page_id')->select('page_id'))->count(),
                'drafts' => null,
            ],
            'proposed' => Proposal::query()->pending()->whereNotNull('page_id')->pluck('page_id')->flip(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(new Page([
            'locale' => Languages::codeOrDefault($request->query('locale')),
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

    /** Start a translation: a draft copy of the page in another language, to translate. */
    public function translate(Request $request, Page $page): RedirectResponse
    {
        $language = Languages::find((string) $request->input('locale'));

        if ($language === null || $language->code === $page->locale) {
            return back()->withErrors(['locale' => __('admin.languages.errors.unknown')]);
        }

        if (! $request->user()->canWriteLanguage($language->code)) {
            return back()->withErrors(['locale' => __('admin.languages.errors.not_yours', ['name' => $language->name])]);
        }

        if ($existing = $page->translation($language->code)) {
            return redirect()->route('admin.pages.edit', $existing)->with('status', __('admin.languages.already_translated', ['name' => $language->name]));
        }

        $translation = $page->newTranslation($language->code);
        $translation->author_id = $request->user()->id;
        $translation->save();
        app(Hooks::class)->fire('translation.created', $translation, $page);

        return redirect()->route('admin.pages.edit', $translation)->with('status', __('admin.languages.translated', [
            'name' => $language->name, 'source' => $page->language()->name,
        ]));
    }

    /** The source's changes have been translated. */
    public function upToDate(Page $page): RedirectResponse
    {
        $this->authorize('update', $page);
        $page->markUpToDate();

        return redirect()->route('admin.pages.edit', $page)->with('status', __('admin.languages.marked_up_to_date'));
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
            'locale' => Languages::codeOrDefault($request->input('locale')),
            'title' => (string) $request->input('title', ''),
            'slug' => (string) $request->input('slug', ''),
            'blocks' => $blocks->sanitize($request->input('blocks'), lenient: true),
            'status' => $request->input('status') === Page::STATUS_PUBLISHED ? Page::STATUS_PUBLISHED : Page::STATUS_DRAFT,
            'is_home' => $request->boolean('is_home'),
            'meta_title' => $request->input('meta_title'),
            'meta_description' => $request->input('meta_description'),
        ]);

        $themes->activate();
        Languages::use($page->locale);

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
            'translations' => $page->adminTranslations(fn (Page $p) => route('admin.pages.edit', $p)),
            'translateUrl' => $page->exists ? route('admin.pages.translate', $page) : null,
            'upToDateUrl' => $page->exists && request()->user()->can('update', $page) ? route('admin.pages.up-to-date', $page) : null,
            'source' => $page->exists ? $page->source() : null,
            'proposals' => $page->exists ? Proposal::query()->pending()->with(['user', 'page'])->where('page_id', $page->id)->latest()->get() : collect(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Page $page = null): array
    {
        return PageInput::validate($request->all(), $request->user(), $page);
    }

    /** @return list<string> */
    private function allowedStatuses(): array
    {
        return PageInput::allowedStatuses(request()->user());
    }

    /** The language a list shows: the one asked for, else the main one, or the user's first when they may not write in it. */
    private static function listLanguage(Request $request): string
    {
        if (Languages::find($request->query('locale'))) {
            return $request->query('locale');
        }

        return $request->user()->canWriteLanguage(Languages::defaultCode())
            ? Languages::defaultCode()
            : (array_key_first($request->user()->writableLanguages()) ?? Languages::defaultCode());
    }
}
