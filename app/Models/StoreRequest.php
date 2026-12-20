<?php

namespace App\Models;

use App\Packages\PackageType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A plugin or theme an AI assistant suggested installing or updating. Only
 * an administrator can carry it out, in the store.
 */
class StoreRequest extends Model
{
    public const PENDING = 'pending';

    public const DONE = 'done';

    public const DISMISSED = 'dismissed';

    protected $fillable = ['type', 'slug', 'action', 'reason', 'user_id', 'access_token_id', 'status', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function packageType(): ?PackageType
    {
        return PackageType::tryFrom($this->type);
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', self::PENDING);
    }

    public function decide(string $status, User $by): void
    {
        $this->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now()]);
    }
}
