<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A change an AI assistant made to a published page or entry, waiting for
 * someone who may publish to apply or discard it. `changes` holds the
 * fields as they would be after the change.
 */
class Proposal extends Model
{
    public const PENDING = 'pending';

    public const APPLIED = 'applied';

    public const DISCARDED = 'discarded';

    protected $fillable = ['page_id', 'entry_id', 'user_id', 'access_token_id', 'changes', 'note', 'status', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'decided_at' => 'datetime'];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /** The page or entry it changes. */
    public function subject(): Page|Entry|null
    {
        return $this->page_id ? $this->page : $this->entry;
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
     * What differs from the page or entry as it is now. An entry's fields
     * are compared one by one, as "fields.<key>".
     *
     * @return array<string, array{label: string, from: mixed, to: mixed, kind: string}>
     */
    public function diff(): array
    {
        $subject = $this->subject();
        $diff = [];

        // Not $this->changes: Eloquent uses that name for its own bookkeeping.
        foreach ((array) $this->getAttribute('changes') as $name => $value) {
            if ($name === 'fields' && $subject instanceof Entry) {
                foreach ($subject->contentType->fieldList() as $field) {
                    $from = $subject->field($field->key);
                    $to = $value[$field->key] ?? null;

                    if ($from != $to) {
                        $diff['fields.'.$field->key] = ['label' => $field->label, 'from' => $field->text($from), 'to' => $field->text($to), 'kind' => 'field'];
                    }
                }

                continue;
            }

            $from = $subject?->getAttribute($name);
            $from = $from instanceof \DateTimeInterface ? $from->format('Y-m-d H:i') : $from;
            $to = $name === 'published_at' && $value ? Carbon::parse($value)->format('Y-m-d H:i') : $value;

            if ($from != $to) {
                $diff[$name] = ['label' => __('admin.ai.fields.'.$name), 'from' => $from, 'to' => $to, 'kind' => $name === 'blocks' ? 'blocks' : 'value'];
            }
        }

        return $diff;
    }

    public function decide(string $status, User $by): void
    {
        $this->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now()]);
    }
}
