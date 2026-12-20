<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A personal access token for the MCP server. An AI assistant with the token
 * acts as its user, with exactly that user's role. Only a SHA-256 hash of
 * the token is stored; the token itself is shown once.
 */
class AccessToken extends Model
{
    public const PREFIX = 'zeems_';

    protected $fillable = ['user_id', 'name', 'token_hash', 'prefix', 'last_used_at', 'expires_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Create a token for a user.
     *
     * @return array{token: self, plain: string} The token, and the text to give the AI assistant.
     */
    public static function issue(User $user, string $name, ?Carbon $expiresAt = null): array
    {
        $plain = self::PREFIX.Str::random(40);

        $token = static::create([
            'user_id' => $user->id,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'prefix' => substr($plain, 0, 12),
            'expires_at' => $expiresAt,
        ]);

        return ['token' => $token, 'plain' => $plain];
    }

    /** The valid token with this text, if any. */
    public static function findValid(string $plain): ?self
    {
        if (! str_starts_with($plain, self::PREFIX) || strlen($plain) > 100) {
            return null;
        }

        $token = static::query()->with('user')->where('token_hash', hash('sha256', $plain))->first();

        return $token && ! $token->isExpired() && $token->user ? $token : null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Remember when it was used, at most once a minute. */
    public function touchUsed(): void
    {
        if ($this->last_used_at === null || $this->last_used_at->lt(now()->subMinute())) {
            $this->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }

    public function scopeValid(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
