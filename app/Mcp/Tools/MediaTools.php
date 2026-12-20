<?php

namespace App\Mcp\Tools;

use App\Auth\Permission;
use App\Languages\Languages;
use App\Mcp\Context;
use App\Mcp\Registry;
use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Media\MediaManager;
use App\Models\Media;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** The media library: list, upload from a URL or as base64, alt texts, delete. */
final class MediaTools
{
    public static function register(Registry $registry): void
    {
        $registry->add(Tool::make('list_media')
            ->title('List media')
            ->description('Files in the media library, newest first. "path" is what image blocks and Markdown use.')
            ->input([
                'search' => ['type' => 'string', 'maxLength' => 100, 'description' => 'Words in the file name or alt text.'],
                'filter' => ['type' => 'string', 'enum' => ['all', 'images', 'missing_alt']],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200],
            ])
            ->permission(Permission::MEDIA_UPLOAD)
            ->readOnly()
            ->handle(function (array $args) {
                $items = Media::query()
                    ->when($args['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('original_name', 'like', "%{$s}%")->orWhere('alt', 'like', "%{$s}%")))
                    ->when(($args['filter'] ?? null) === 'images', fn ($q) => $q->images())
                    ->when(($args['filter'] ?? null) === 'missing_alt', fn ($q) => $q->missingAlt())
                    ->latest()->limit($args['limit'] ?? 50)->get();

                return ['media' => $items->map(fn (Media $m) => self::item($m))->all()];
            }));

        $registry->add(Tool::make('upload_media')
            ->title('Upload media')
            ->description('Add an image (JPEG, PNG, GIF, WebP) or PDF to the library, from an https:// URL or as base64. Always give images an alt text that describes them.')
            ->input([
                'url' => ['type' => 'string', 'maxLength' => 2000, 'description' => 'An https:// address to download the file from.'],
                'data_base64' => ['type' => 'string', 'description' => 'The file\'s contents, base64-encoded, instead of a URL.'],
                'filename' => ['type' => 'string', 'maxLength' => 200, 'description' => 'The file name, e.g. "team-photo.jpg".'],
                'alt' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Alt text for images.'],
            ])
            ->permission(Permission::MEDIA_UPLOAD)
            ->handle(function (array $args, Context $context) {
                $file = self::download($args);

                try {
                    $media = app(MediaManager::class)->store($file, $context->user, $args['alt'] ?? null);
                } finally {
                    @unlink($file->getRealPath());
                }

                $context->subject('media', $media->id);

                return ['media' => self::item($media)];
            }));

        $registry->add(Tool::make('update_media')
            ->title('Set alt text')
            ->description('Change a file\'s alt text. It is used everywhere the image appears, unless a page sets its own. Give a locale for the alt text in another of the site\'s languages.')
            ->input([
                'id' => ['type' => 'integer'],
                'alt' => ['type' => ['string', 'null'], 'maxLength' => 500],
                'locale' => ['type' => 'string', 'maxLength' => 12, 'description' => 'A language from list_languages. Default: the main language.'],
            ], ['id', 'alt'])
            ->permission(Permission::MEDIA_UPLOAD)
            ->handle(function (array $args, Context $context) {
                $media = Media::query()->findOrFail($args['id']);
                $context->subject('media', $media->id);
                Gate::forUser($context->user)->authorize('update', $media);
                $locale = $args['locale'] ?? Languages::defaultCode();
                PageTools::checkLocale($locale);

                if ($locale === Languages::defaultCode()) {
                    $media->update(['alt' => $args['alt']]);
                } else {
                    $translations = (array) $media->alt_translations;
                    $translations[$locale] = $args['alt'];
                    $media->update(['alt_translations' => array_filter($translations, fn ($alt) => filled($alt)) ?: null]);
                }

                return ['media' => self::item($media)];
            }));

        $registry->add(Tool::make('delete_media')
            ->title('Delete media')
            ->description('Delete a file and its image sizes. Pages that show it will miss the image.')
            ->input(['id' => ['type' => 'integer']], ['id'])
            ->permission(Permission::MEDIA_UPLOAD)
            ->destructive()
            ->handle(function (array $args, Context $context) {
                $media = Media::query()->findOrFail($args['id']);
                $context->subject('media', $media->id);
                Gate::forUser($context->user)->authorize('delete', $media);
                $usedBy = $media->usedBy()->pluck('title')->all();
                app(MediaManager::class)->delete($media);

                return array_filter(['deleted' => true, 'was_used_by' => $usedBy ?: null]);
            }));
    }

    /** @return array<string, mixed> */
    public static function item(Media $media): array
    {
        return [
            'id' => $media->id,
            'name' => $media->original_name,
            'path' => $media->relativeUrl(),
            'url' => $media->url(),
            'type' => $media->mime_type,
            'width' => $media->width,
            'height' => $media->height,
            'alt' => $media->alt,
            'alt_translations' => $media->alt_translations ?: null,
            'markdown' => $media->markdown(),
        ];
    }

    private static function download(array $args): UploadedFile
    {
        $max = (int) config('zeems.media.max_kb') * 1024;
        $name = trim((string) ($args['filename'] ?? ''));

        if (isset($args['data_base64'])) {
            $bytes = base64_decode(preg_replace('~^data:[^,]*,~', '', $args['data_base64']), true);

            if ($bytes === false || $bytes === '') {
                throw new ToolError(__('admin.ai.errors.bad_base64'));
            }
        } elseif (isset($args['url'])) {
            $url = $args['url'];
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));

            if (! str_starts_with(strtolower($url), 'https://') || $host === '' || self::isPrivateHost($host)) {
                throw new ToolError(__('admin.ai.errors.bad_url'));
            }

            try {
                $response = Http::timeout(30)->withOptions(['allow_redirects' => false])->get($url);
            } catch (ConnectionException $e) {
                throw new ToolError(__('admin.ai.errors.download_failed', ['error' => $e->getMessage()]));
            }

            if (! $response->successful()) {
                throw new ToolError(__('admin.ai.errors.download_failed', ['error' => 'HTTP '.$response->status()]));
            }

            $bytes = $response->body();
            $name = $name ?: basename((string) parse_url($url, PHP_URL_PATH));
        } else {
            throw new ToolError(__('admin.ai.errors.no_file'));
        }

        if (strlen($bytes) > $max) {
            throw new ToolError(__('admin.media.too_large', ['max' => round($max / 1048576).' MB']));
        }

        $path = tempnam(sys_get_temp_dir(), 'zeems-mcp-');
        file_put_contents($path, $bytes);
        $file = new UploadedFile($path, Str::limit($name ?: 'file', 200, ''), null, null, true);

        if (! array_key_exists(MediaManager::detectMime($file), MediaManager::TYPES)) {
            @unlink($path);

            throw new ToolError(__('admin.media.bad_type'));
        }

        return $file;
    }

    /** Addresses on the server's own network are refused, so a URL cannot reach internal services. */
    private static function isPrivateHost(string $host): bool
    {
        $host = trim($host, '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if ($ips === [] || $host === 'localhost') {
            return $host === 'localhost' || ! app()->runningUnitTests();
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return true;
            }
        }

        return false;
    }
}
