<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A key for the headless API. It reads published content and nothing else,
 * so it is safe to put in a front end's build settings. Only a SHA-256
 * hash is stored; the key itself is shown once.
 */
class ApiKey extends Model
{
    public const PREFIX = 'zapi_';

    protected $fillable = ['name', 'key_hash', 'prefix', 'created_by', 'last_used_at'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array{key: self, plain: string} */
    public static function issue(string $name, ?User $by = null): array
    {
        $plain = self::PREFIX.Str::random(40);

        $key = static::create([
            'name' => $name,
            'key_hash' => hash('sha256', $plain),
            'prefix' => substr($plain, 0, 12),
            'created_by' => $by?->id,
        ]);

        return ['key' => $key, 'plain' => $plain];
    }

    public static function findValid(string $plain): ?self
    {
        if (! str_starts_with($plain, self::PREFIX) || strlen($plain) > 100) {
            return null;
        }

        return static::query()->where('key_hash', hash('sha256', $plain))->first();
    }

    /** Remember when it was used, at most once a minute. */
    public function touchUsed(): void
    {
        if ($this->last_used_at === null || $this->last_used_at->lt(now()->subMinute())) {
            $this->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }
}
