<?php

namespace App\Media;

use App\Models\Media;
use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stores uploads and makes responsive image variants with GD.
 *
 * JPEG and PNG originals are re-encoded on upload: that applies the EXIF
 * orientation, strips EXIF data (camera details, GPS position) and scales
 * down images larger than needed. GIFs are kept as uploaded, so animations
 * survive.
 */
class MediaManager
{
    /** Types the library accepts, by MIME type as detected from the file's contents. */
    public const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function __construct(private readonly string $root) {}

    public static function fromConfig(): self
    {
        return new self(rtrim(config('zeems.media.path'), '/'));
    }

    /** The MIME type read from the file's bytes, never from its name or the browser. */
    public static function detectMime(UploadedFile $file): string
    {
        return (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
    }

    /**
     * The largest file that can be uploaded, in KB: the smaller of ZeeMS's own
     * limit and PHP's upload_max_filesize and post_max_size. The admin sends
     * files one per request, so post_max_size limits each file, not the batch.
     */
    public static function maxKb(): int
    {
        $limits = [config('zeems.media.max_kb')];

        foreach (['upload_max_filesize', 'post_max_size'] as $ini) {
            $bytes = self::iniBytes((string) ini_get($ini));
            if ($bytes > 0) {
                $limits[] = intdiv($bytes, 1024);
            }
        }

        return (int) min($limits);
    }

    /** A php.ini size such as "8M" in bytes. */
    public static function iniBytes(string $value): int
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

    public function root(): string
    {
        return $this->root;
    }

    public function url(string $path): string
    {
        return url(config('zeems.media.url_prefix').'/'.$path);
    }

    public function store(UploadedFile $file, ?User $user = null, ?string $alt = null): Media
    {
        $mime = self::detectMime($file);
        $extension = self::TYPES[$mime] ?? throw new RuntimeException("Unsupported file type: $mime");

        $name = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file';
        $name = Str::limit($name, 80, '').'-'.Str::lower(Str::random(6));
        $dir = now()->format('Y/m');
        $path = "$dir/$name.$extension";
        $target = $this->root.'/'.$path;

        File::ensureDirectoryExists(dirname($target));

        $width = $height = null;
        $variants = [];

        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) && $this->gdCan($mime)) {
            $image = $this->load($file->getRealPath(), $mime);
            $image = $this->limit($image, (int) config('zeems.media.max_dimension'));
            $this->save($image, $target, $extension);
            [$width, $height] = [imagesx($image), imagesy($image)];
            $variants = $this->makeVariants($image, "$dir/$name", $extension);
            imagedestroy($image);
        } else {
            $file->move(dirname($target), basename($target));

            if (str_starts_with($mime, 'image/') && ($size = @getimagesize($target))) {
                [$width, $height] = $size;
            }
        }

        return Media::create([
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime_type' => $mime,
            'size' => filesize($target),
            'width' => $width,
            'height' => $height,
            'alt' => $alt,
            'variants' => $variants,
            'uploaded_by' => $user?->id,
        ]);
    }

    public function delete(Media $media): void
    {
        foreach ([$media->path, ...array_column($media->variants ?? [], 'path')] as $path) {
            File::delete($this->root.'/'.$path);
        }

        $media->delete();
    }

    /** Formats this server can write variants in, best first. */
    public function variantFormats(): array
    {
        return array_values(array_filter([
            function_exists('imageavif') && (gd_info()['AVIF Support'] ?? false) ? 'avif' : null,
            function_exists('imagewebp') ? 'webp' : null,
        ]));
    }

    /**
     * @return list<array{width: int, format: string, path: string}>
     */
    private function makeVariants(GdImage $image, string $base, string $extension): array
    {
        $variants = [];
        $original = imagesx($image);

        foreach ($this->variantFormats() as $format) {
            $widths = array_filter(config('zeems.media.widths'), fn ($w) => $w < $original);

            // Always offer the full size in the modern format too.
            if ($format !== $extension) {
                $widths[] = $original;
            }

            foreach (array_unique($widths) as $width) {
                $resized = $width === $original ? $image : imagescale($image, $width, -1, IMG_BICUBIC);
                $path = "$base-$width.$format";
                $this->save($resized, $this->root.'/'.$path, $format);
                $variants[] = ['width' => $width, 'format' => $format, 'path' => $path];

                if ($resized !== $image) {
                    imagedestroy($resized);
                }
            }
        }

        return $variants;
    }

    private function load(string $file, string $mime): GdImage
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($file),
            'image/png' => @imagecreatefrompng($file),
            'image/webp' => @imagecreatefromwebp($file),
        };

        if (! $image) {
            throw new RuntimeException('The image could not be read. It may be damaged.');
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($file)['Orientation'] ?? 1);
            $image = match ($orientation) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => $image,
            };
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    private function limit(GdImage $image, int $max): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);

        if (max($w, $h) <= $max) {
            return $image;
        }

        $scaled = $w >= $h
            ? imagescale($image, $max, -1, IMG_BICUBIC)
            : imagescale($image, (int) round($w * $max / $h), $max, IMG_BICUBIC);
        imagedestroy($image);
        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);

        return $scaled;
    }

    private function save(GdImage $image, string $target, string $format): void
    {
        $quality = (int) config('zeems.media.quality');

        $ok = match ($format) {
            'jpg' => imagejpeg($image, $target, 88),
            'png' => imagepng($image, $target, 8),
            'webp' => imagewebp($image, $target, $quality),
            'avif' => imageavif($image, $target, $quality - 20),
        };

        if (! $ok) {
            throw new RuntimeException("Could not write $target.");
        }
    }

    private function gdCan(string $mime): bool
    {
        return extension_loaded('gd') && match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg'),
            'image/png' => function_exists('imagecreatefrompng'),
            'image/webp' => function_exists('imagecreatefromwebp'),
            default => false,
        };
    }
}
