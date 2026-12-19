<?php

namespace App\Media;

use App\Models\Media;

/**
 * Turns plain <img> tags that point into the media library into fast,
 * responsive images: <picture> with AVIF/WebP sources and srcset, width and
 * height (no layout shift), lazy loading, and the library's alt text when the
 * content has none. The first image loads eagerly, as it is often the largest
 * thing on screen (LCP). An <img sizes="…"> keeps its own sizes, for wide images.
 */
class ResponsiveImages
{
    private const SIZES = '(max-width: 760px) 100vw, 720px';

    public function __construct(private readonly MediaManager $media) {}

    public function enhance(string $html): string
    {
        $prefix = '/'.config('zeems.media.url_prefix').'/';

        if (! str_contains($html, $prefix)) {
            return $html;
        }

        preg_match_all('/<img\b[^>]*>/i', $html, $matches);
        $paths = [];
        foreach ($matches[0] as $tag) {
            if (($path = $this->mediaPath($this->attr($tag, 'src'), $prefix)) !== null) {
                $paths[] = $path;
            }
        }

        if (! $paths) {
            return $html;
        }

        $library = Media::query()->whereIn('path', array_unique($paths))->get()->keyBy('path');
        $first = true;

        return preg_replace_callback('/<img\b[^>]*>/i', function ($m) use ($library, $prefix, &$first) {
            $path = $this->mediaPath($this->attr($m[0], 'src'), $prefix);
            $media = $path !== null ? $library->get($path) : null;

            if (! $media || ! $media->isImage()) {
                return $m[0];
            }

            $html = $this->picture($media, $this->attr($m[0], 'alt'), $this->attr($m[0], 'title'), $this->attr($m[0], 'sizes'), $first);
            $first = false;

            return $html;
        }, $html);
    }

    private function picture(Media $media, ?string $alt, ?string $title, ?string $sizes, bool $eager): string
    {
        $sizes = $sizes ?: self::SIZES;
        $alt = ($alt !== null && $alt !== '') ? $alt : (string) $media->alt;
        $extension = pathinfo($media->path, PATHINFO_EXTENSION);
        $sources = '';

        foreach ($media->variantsByFormat() as $format => $variants) {
            $set = array_map(fn ($v) => $this->media->url($v['path']).' '.$v['width'].'w', $variants);

            if ($format === $extension && $media->width && ! in_array($media->width, array_column($variants, 'width'))) {
                $set[] = $media->url().' '.$media->width.'w';
            }

            $sources .= sprintf('<source type="image/%s" srcset="%s" sizes="%s">', $format, e(implode(', ', $set)), e($sizes));
        }

        $img = sprintf(
            '<img src="%s" alt="%s"%s%s %s decoding="async">',
            e($media->url()),
            e($alt),
            $title ? ' title="'.e($title).'"' : '',
            $media->width && $media->height ? sprintf(' width="%d" height="%d"', $media->width, $media->height) : '',
            $eager ? 'fetchpriority="high"' : 'loading="lazy"',
        );

        return $sources ? "<picture>$sources$img</picture>" : $img;
    }

    /** "2026/12/photo.jpg" for "/media/2026/12/photo.jpg" or "https://site/media/2026/12/photo.jpg". */
    private function mediaPath(?string $src, string $prefix): ?string
    {
        if ($src === null) {
            return null;
        }

        $path = parse_url(html_entity_decode($src), PHP_URL_PATH) ?? '';
        $base = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/');

        if ($base !== '' && str_starts_with($path, $base.'/')) {
            $path = substr($path, strlen($base));
        }

        return str_starts_with($path, $prefix) ? rawurldecode(substr($path, strlen($prefix))) : null;
    }

    private function attr(string $tag, string $name): ?string
    {
        return preg_match('/\s'.$name.'="([^"]*)"/i', $tag, $m) ? html_entity_decode($m[1], ENT_QUOTES) : null;
    }
}
