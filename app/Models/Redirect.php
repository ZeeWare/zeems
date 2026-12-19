<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Redirect extends Model
{
    protected $fillable = ['from_path', 'to_path', 'status_code', 'automatic'];

    protected function casts(): array
    {
        return [
            'automatic' => 'boolean',
            'last_hit_at' => 'datetime',
        ];
    }

    /** "/Foo/bar/" and "foo/bar" are the same path. */
    public static function normalize(string $path): string
    {
        $path = parse_url($path, PHP_URL_PATH) ?: '/';

        return '/'.trim(strtolower(rawurldecode($path)), '/');
    }

    /**
     * Add an automatic 301, and point existing redirects to the old path at the
     * new one, so visitors never follow a chain.
     */
    public static function remember(string $from, string $to): void
    {
        $from = self::normalize($from);
        // A full address (another language's own domain) is kept as it is.
        $to = preg_match('~^https?://~i', $to) ? $to : self::normalize($to);

        if ($from === $to) {
            return;
        }

        // A page now lives at $to, so a redirect away from it would hide it.
        static::query()->where('from_path', $to)->delete();
        static::query()->where('to_path', $from)->update(['to_path' => $to]);

        static::query()->updateOrCreate(
            ['from_path' => $from],
            ['to_path' => $to, 'status_code' => 301, 'automatic' => true],
        );
    }

    public static function findFor(string $path): ?self
    {
        return static::query()->where('from_path', self::normalize($path))->first();
    }

    public function recordHit(): void
    {
        $this->newQuery()->whereKey($this->getKey())->update([
            'hits' => $this->hits + 1,
            'last_hit_at' => now(),
        ]);
    }
}
