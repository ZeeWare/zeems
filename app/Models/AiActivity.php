<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One tool call by an AI assistant through the MCP server: who (the token
 * and its user), what (the tool and its arguments, secrets hidden) and how
 * it went. Kept for 90 days.
 */
class AiActivity extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const OK = 'ok';

    public const ERROR = 'error';

    /** Refused: not allowed for the token's user. */
    public const DENIED = 'denied';

    /** A change saved for review instead of made. */
    public const PROPOSED = 'proposed';

    protected $table = 'ai_activity';

    protected $fillable = ['user_id', 'access_token_id', 'token_name', 'tool', 'arguments', 'outcome', 'message', 'subject_type', 'subject_id'];

    protected function casts(): array
    {
        return ['arguments' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function token(): BelongsTo
    {
        return $this->belongsTo(AccessToken::class, 'access_token_id');
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(90));
    }

    /**
     * Arguments as they are logged: secrets and file contents hidden, long
     * texts shortened.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function redact(array $arguments, int $depth = 0): array
    {
        foreach ($arguments as $key => $value) {
            if (is_string($key) && preg_match('/pass|secret|token|key|credential|data_base64|content_base64/i', $key)) {
                $arguments[$key] = '[hidden]';
            } elseif (is_array($value)) {
                $arguments[$key] = $depth < 3 ? self::redact($value, $depth + 1) : '[…]';
            } elseif (is_string($value) && mb_strlen($value) > 300) {
                $arguments[$key] = mb_substr($value, 0, 300).'… ('.mb_strlen($value).' characters)';
            }
        }

        return $arguments;
    }
}
