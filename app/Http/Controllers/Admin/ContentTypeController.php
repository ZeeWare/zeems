<?php

namespace App\Http\Controllers\Admin;

use App\Content\ContentTypeInput;
use App\Content\Presets;
use App\Http\Controllers\Controller;
use App\Models\ContentType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Content types, for administrators: create one (empty or from a preset),
 * change its fields and settings, and delete it while it has no entries.
 */
class ContentTypeController extends Controller
{
    public function index(): View
    {
        return view('admin.content-types.index', [
            'types' => ContentType::query()->withCount('entries')->orderBy('name_plural')->get(),
            'presets' => Presets::all(),
        ]);
    }

    public function create(Request $request): View
    {
        $preset = Presets::all()[$request->query('preset')] ?? null;

        // A preset's address may be taken: make it unique.
        if ($preset) {
            while (ContentType::query()->where('handle', $preset['handle'])->exists()) {
                $preset['handle'] .= '_2';
            }
            while (ContentType::query()->where('prefix', $preset['prefix'])->exists()) {
                $preset['prefix'] .= '-2';
            }
        }

        return $this->form(new ContentType($preset ?? [
            'fields' => [],
            'settings' => ContentType::DEFAULTS,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $type = ContentType::create(ContentTypeInput::validate($request->all()));

        return redirect()->route('admin.entries.index', $type)->with('status', __('admin.content.created', ['name' => $type->name_plural]));
    }

    public function edit(ContentType $contentType): View
    {
        return $this->form($contentType);
    }

    public function update(Request $request, ContentType $contentType): RedirectResponse
    {
        $contentType->update(ContentTypeInput::validate($request->all(), $contentType));

        return redirect()->route('admin.content-types.edit', $contentType)->with('status', __('admin.content.saved', ['name' => $contentType->name_plural]));
    }

    public function destroy(ContentType $contentType): RedirectResponse
    {
        if ($contentType->entries()->exists()) {
            return back()->withErrors(['type' => __('admin.content.errors.has_entries', ['name' => $contentType->name_plural])]);
        }

        $contentType->delete();

        return redirect()->route('admin.content-types.index')->with('status', __('admin.content.deleted', ['name' => $contentType->name_plural]));
    }

    private function form(ContentType $type): View
    {
        $fields = old('fields') !== null ? array_values((array) old('fields')) : array_map(fn ($field) => [
            ...$field,
            'options' => ContentTypeInput::optionsText((array) ($field['options'] ?? [])),
        ], (array) $type->getAttribute('fields'));

        return view('admin.content-types.form', [
            'contentType' => $type,
            'fields' => $fields,
            'settings' => array_merge(ContentType::DEFAULTS, (array) $type->settings),
        ]);
    }
}
