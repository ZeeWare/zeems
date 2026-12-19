<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A change to a published page made by an AI assistant, waiting for someone
 * who may publish to apply or discard it. `changes` holds the page's fields
 * as they would be after the change.
 */
class PageProposal extends Model
{
    public const PENDING = 'pending';

    public const APPLIED = 'applied';

    public const DISCARDED = 'discarded';

    protected $fillable = ['page_id', 'user_id', 'access_token_id', 'changes', 'note', 'status', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'decided_at' => 'datetime'];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function token(): BelongsTo
    {
        return $this->belongsTo(AccessToken::class, 'access_token_id');
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', self::PENDING);
    }

    /**
     * The fields that differ from the page as it is now.
     *
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public function diff(): array
    {
        $diff = [];

        // Not $this->changes: Eloquent uses that name for its own bookkeeping.
        foreach ((array) $this->getAttribute('changes') as $field => $value) {
            $current = $this->page?->getAttribute($field);
            $current = $current instanceof \DateTimeInterface ? $current->format('Y-m-d H:i') : $current;
            $value = $field === 'published_at' && $value ? Carbon::parse($value)->format('Y-m-d H:i') : $value;

            if ($current != $value) {
                $diff[$field] = ['from' => $current, 'to' => $value];
            }
        }

        return $diff;
    }

    public function decide(string $status, User $by): void
    {
        $this->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now()]);
    }
}
