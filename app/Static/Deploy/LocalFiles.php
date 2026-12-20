<?php

namespace App\Static\Deploy;

use Illuminate\Support\Facades\File;

/**
 * The files of a static build, ready to send: relative path, size and
 * checksums. Assets come first and HTML last, so a page never goes live
 * before the files it uses.
 */
final class LocalFiles
{
    /** Never sent: the build marker. Files ending in .zeems-tmp are being written by a build. */
    private const SKIP = ['.zeems-build'];

    /** @var array<string, array{path: string, size: int, md5: string, sha1: string}> */
    public readonly array $files;

    public function __construct(public readonly string $root)
    {
        if (! is_file($root.'/index.html')) {
            throw new DeployException(__('admin.deploy.errors.not_built'));
        }

        $files = [];

        foreach (File::allFiles($root, hidden: true) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());

            if (in_array($relative, self::SKIP, true) || str_ends_with($relative, '.zeems-tmp')) {
                continue;
            }

            $md5 = @md5_file($file->getPathname());
            if ($md5 === false) {
                continue; // Removed by a build in the meantime.
            }

            $files[$relative] = [
                'path' => $file->getPathname(),
                'size' => (int) @filesize($file->getPathname()),
                'md5' => $md5,
                'sha1' => (string) @sha1_file($file->getPathname()),
            ];
        }

        uksort($files, fn ($a, $b) => [self::isPage($a), $a === 'index.html', $a] <=> [self::isPage($b), $b === 'index.html', $b]);

        $this->files = $files;
    }

    public static function isPage(string $path): bool
    {
        return str_ends_with($path, '.html');
    }

    /** The Content-Type to send a file with. */
    public static function mimeType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'html' => 'text/html; charset=utf-8',
            'css' => 'text/css; charset=utf-8',
            'js' => 'text/javascript; charset=utf-8',
            'json', 'webmanifest' => 'application/json',
            'xml' => 'application/xml; charset=utf-8',
            'txt' => 'text/plain; charset=utf-8',
            'svg' => 'image/svg+xml',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'ico' => 'image/x-icon',
            'pdf' => 'application/pdf',
            'woff2' => 'font/woff2',
            'woff' => 'font/woff',
            default => $path === '_redirects' ? 'text/plain; charset=utf-8' : 'application/octet-stream',
        };
    }

    /**
     * How long browsers and CDNs may keep a file. Media files never change
     * (new uploads get new names); pages change whenever content does.
     */
    public static function cacheControl(string $path): string
    {
        return match (true) {
            str_starts_with($path, 'media/') => 'public, max-age=31536000, immutable',
            str_starts_with($path, 'themes/') => 'public, max-age=86400',
            default => 'public, max-age=0, must-revalidate',
        };
    }
}
