<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Languages\Languages;
use App\Media\MediaManager;
use App\Models\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class MediaController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $query = Media::query()
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('original_name', 'like', "%$term%")->orWhere('alt', 'like', "%$term%")))
            ->when($request->query('filter') === 'images', fn ($q) => $q->images())
            ->when($request->query('filter') === 'missing-alt', fn ($q) => $q->missingAlt())
            ->latest();

        if ($request->wantsJson()) {
            return response()->json($query->limit(100)->get()->map(fn (Media $m) => $this->json($m)));
        }

        return view('admin.media.index', [
            'items' => $query->paginate(48)->withQueryString(),
            'missingAlt' => Media::query()->missingAlt()->count(),
            'maxKb' => $this->maxKb(),
        ]);
    }

    public function store(Request $request, MediaManager $manager): RedirectResponse|JsonResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'max:20'],
            'files.*' => ['file', 'max:'.$this->maxKb(), function ($attribute, $file, $fail) {
                if (! array_key_exists(MediaManager::detectMime($file), MediaManager::TYPES)) {
                    $fail(__('admin.media.bad_type'));
                }
            }],
            'alt' => ['nullable', 'string', 'max:500'],
        ], [
            'files.*.uploaded' => __('admin.media.too_large', ['max' => $this->maxKb() >= 1024 ? round($this->maxKb() / 1024).' MB' : $this->maxKb().' KB']),
            'files.*.max' => __('admin.media.too_large', ['max' => round($this->maxKb() / 1024).' MB']),
        ]);

        $stored = [];
        $errors = [];

        foreach ($request->file('files') as $file) {
            try {
                $stored[] = $manager->store($file, $request->user(), $request->input('alt'));
            } catch (Throwable $e) {
                report($e);
                $errors[] = $file->getClientOriginalName().': '.$e->getMessage();
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'items' => array_map(fn (Media $m) => $this->json($m), $stored),
                'errors' => $errors,
            ], $stored ? 201 : 422);
        }

        $response = redirect()->route('admin.media.index')
            ->with('status', trans_choice('admin.media.uploaded', count($stored), ['count' => count($stored)]));

        return $errors ? $response->withErrors(['files' => implode(' ', $errors)]) : $response;
    }

    public function edit(Media $medium): View
    {
        $this->authorize('update', $medium);

        return view('admin.media.edit', ['media' => $medium, 'usedBy' => $medium->usedBy()]);
    }

    public function update(Request $request, Media $medium): RedirectResponse
    {
        $this->authorize('update', $medium);
        $data = $request->validate(['alt' => ['nullable', 'string', 'max:500'], 'alt_translations' => ['nullable', 'array'], 'alt_translations.*' => ['nullable', 'string', 'max:500']]);
        // Alt text in the other languages; empty means the main language's.
        $data['alt_translations'] = array_filter(
            array_intersect_key((array) ($data['alt_translations'] ?? []), Languages::all()),
            fn ($alt) => filled($alt),
        ) ?: null;
        $medium->update($data);

        return redirect()->route('admin.media.edit', $medium)->with('status', __('admin.media.saved'));
    }

    public function destroy(Media $medium, MediaManager $manager): RedirectResponse
    {
        $this->authorize('delete', $medium);
        $manager->delete($medium);

        return redirect()->route('admin.media.index')->with('status', __('admin.media.deleted'));
    }

    private function json(Media $media): array
    {
        return [
            'id' => $media->id,
            'name' => $media->original_name,
            'url' => $media->url(),
            'path' => $media->relativeUrl(),
            'thumb' => $media->thumbnailUrl(),
            'image' => $media->isImage(),
            'alt' => $media->alt,
            'width' => $media->width,
            'height' => $media->height,
            'markdown' => $media->markdown(),
            'edit' => request()->user()?->can('update', $media) ? route('admin.media.edit', $media) : null,
        ];
    }

    /** The smaller of ZeeMS's limit and PHP's upload limits, in KB. */
    private function maxKb(): int
    {
        $limits = [config('zeems.media.max_kb')];

        foreach (['upload_max_filesize', 'post_max_size'] as $ini) {
            $bytes = $this->iniBytes((string) ini_get($ini));
            if ($bytes > 0) {
                $limits[] = intdiv($bytes, 1024);
            }
        }

        return (int) min($limits);
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
