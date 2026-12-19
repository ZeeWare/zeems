<?php

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use App\Theme\ThemeManager;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves files from a theme's assets/ folder, so themes work on hosts where
 * symlinks into public/ are not possible.
 */
class ThemeAssetController extends Controller
{
    private const TYPES = [
        'css' => 'text/css',
        'js' => 'text/javascript',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
    ];

    public function __invoke(ThemeManager $themes, string $theme, string $path): BinaryFileResponse
    {
        abort_unless($themes->exists($theme), 404);

        $root = realpath($themes->path($theme, 'assets'));
        $file = realpath($themes->path($theme, 'assets/'.$path));
        $type = self::TYPES[strtolower(pathinfo((string) $file, PATHINFO_EXTENSION))] ?? null;

        abort_unless($root && $file && $type && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file), 404);

        return response()->file($file, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
