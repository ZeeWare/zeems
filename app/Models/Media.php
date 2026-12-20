<?php

namespace App\Models;

use App\Languages\Languages;
use App\Media\MediaManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * A file in the media library. Images also have responsive variants:
 * [{"width": 960, "format": "webp", "path": "2026/12/photo-ab12-960.webp"}, …]
 */
class Media extends Model
{
    protected $table = 'media';

    protected $fillable = ['path', 'original_name', 'mime_type', 'size', 'width', 'height', 'alt', 'alt_translations', 'variants', 'uploaded_by'];

    protected function casts(): array
    {
        return ['variants' => 'array', 'alt_translations' => 'array'];
    }

    /** The alt text in a language (by default the one being shown), or the main language's. */
    public function altFor(?string $code = null): string
    {
        $code ??= Languages::currentCode();
        $own = $code !== Languages::defaultCode() ? (((array) $this->alt_translations)[$code] ?? null) : null;

        return (string) (filled($own) ? $own : $this->alt);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    /** The site-relative address, as used in page content: "/media/2026/12/photo.jpg". */
    public function relativeUrl(): string
    {
        return '/'.config('zeems.media.url_prefix').'/'.$this->path;
    }

    public function url(): string
    {
        return url($this->relativeUrl());
    }

    /** The smallest variant, for thumbnails in the admin. */
    public function thumbnailUrl(): string
    {
        $variant = collect($this->variants ?? [])->where('format', 'webp')->sortBy('width')->first();

        return $variant ? app(MediaManager::class)->url($variant['path']) : $this->url();
    }

    /**
     * @return array<string, list<array{width: int, path: string}>> Variants grouped by format, smallest first.
     */
    public function variantsByFormat(): array
    {
        return collect($this->variants ?? [])
            ->sortBy('width')
            ->groupBy('format')
            ->map(fn ($v) => $v->values()->all())
            ->all();
    }

    /**
     * Markdown that inserts this file into a page. Images get no alt text
     * here: it comes from the library when the page renders, so it stays in
     * one place. Text written between the brackets overrides it.
     */
    public function markdown(): string
    {
        return $this->isImage()
            ? "![]({$this->relativeUrl()})"
            : '['.str_replace(['[', ']'], '', $this->original_name)."]({$this->relativeUrl()})";
    }

    public function scopeImages(Builder $query): void
    {
        $query->where('mime_type', 'like', 'image/%');
    }

    public function scopeMissingAlt(Builder $query): void
    {
        $query->images()->where(fn ($q) => $q->whereNull('alt')->orWhere('alt', ''));
    }

    /** Pages whose blocks or social image refer to this file. */
    public function usedBy(): Collection
    {
        $needle = $this->relativeUrl();

        return Page::query()
            ->where('blocks', 'like', '%'.$needle.'%')
            ->orWhere('og_image', 'like', '%'.$needle)
            ->get(['id', 'title']);
    }

    public function humanSize(): string
    {
        $size = $this->size;
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($size < 1024 || $unit === 'GB') {
                return ($unit === 'B' ? $size : number_format($size, 1)).' '.$unit;
            }
            $size /= 1024;
        }

        return '';
    }
}
