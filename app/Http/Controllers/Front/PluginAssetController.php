<?php

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use App\Plugins\PluginManager;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves files from an enabled plugin's assets/ folder.
 */
class PluginAssetController extends Controller
{
    public function __invoke(PluginManager $plugins, string $plugin, string $path): BinaryFileResponse
    {
        $folder = $plugins->assetFolders()[$plugin] ?? null;
        abort_unless($folder, 404);

        $root = realpath($folder);
        $file = realpath($folder.'/'.$path);
        $type = ThemeAssetController::TYPES[strtolower(pathinfo((string) $file, PATHINFO_EXTENSION))] ?? null;

        abort_unless($root && $file && $type && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file), 404);

        return response()->file($file, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
