<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PageController extends Controller
{
    public function index(): View
    {
        return view('admin.pages.index', [
            'pages' => Page::query()->orderByDesc('is_home')->orderByDesc('updated_at')->paginate(25),
        ]);
    }

    public function create(): View
    {
        return view('admin.pages.form', ['page' => new Page(['status' => Page::STATUS_DRAFT])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $page = Page::create($this->validated($request) + ['author_id' => $request->user()->id]);

        return redirect()->route('admin.pages.edit', $page)->with('status', __('admin.pages.saved'));
    }

    public function edit(Page $page): View
    {
        return view('admin.pages.form', ['page' => $page]);
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        $page->update($this->validated($request, $page));

        return redirect()->route('admin.pages.edit', $page)->with('status', __('admin.pages.saved'));
    }

    public function destroy(Page $page): RedirectResponse
    {
        $page->delete();

        return redirect()->route('admin.pages.index')->with('status', __('admin.pages.deleted'));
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
            'content' => ['nullable', 'string'],
            'status' => ['required', Rule::in([Page::STATUS_DRAFT, Page::STATUS_PUBLISHED])],
            'published_at' => ['nullable', 'date'],
            'is_home' => ['boolean'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'url', 'max:255'],
            'noindex' => ['boolean'],
            'og_image' => ['nullable', 'url', 'max:255'],
        ]);

        $data['is_home'] = $request->boolean('is_home');
        $data['noindex'] = $request->boolean('noindex');

        return $data;
    }
}
