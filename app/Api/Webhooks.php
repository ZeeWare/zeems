<?php

namespace App\Api;

use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tells a headless front end that content changed, so it can rebuild or
 * clear its cache: a POST to each address in Settings → Headless API, once
 * per request, after the response, with what changed:
 *
 *   {"event": "content.changed", "changes": [{"type": "page", "id": 4, "action": "updated", "path": "/about"}]}
 *
 * Signed with the webhook secret: X-ZeeMS-Signature: sha256=<HMAC of the body>.
 * Drafts that stay drafts are not changes anyone can see, and are not sent.
 */
final class Webhooks
{
    /** @var list<array<string, mixed>> */
    private static array $pending = [];

    public static function changed(Model $model, bool $deleted = false): void
    {
        if (! Api::enabled() || Api::webhooks() === []) {
            return;
        }

        $change = match (true) {
            $model instanceof Page, $model instanceof Entry => self::content($model, $deleted),
            $model instanceof Media => ['type' => 'media', 'id' => $model->id, 'path' => $model->relativeUrl()],
            $model instanceof Redirect => ['type' => 'redirect', 'id' => $model->id, 'path' => $model->from_path],
            $model instanceof ContentType => ['type' => 'content_type', 'id' => $model->id, 'handle' => $model->handle],
            default => null,
        };

        if ($change === null) {
            return;
        }

        $change['action'] = $deleted ? 'deleted' : ($model->wasRecentlyCreated ? 'created' : 'updated');

        if (self::$pending === []) {
            dispatch(fn () => self::send())->afterResponse();
        }

        self::$pending[] = $change;
    }

    /** @return array<string, mixed>|null */
    private static function content(Page|Entry $model, bool $deleted): ?array
    {
        $raw = $model->getRawOriginal();
        $before = $raw === [] ? null : (clone $model)->setRawAttributes($raw, true);
        $wasShown = $before !== null && $before->isPublished();
        $isShown = ! $deleted && $model->isPublished();

        if (! $wasShown && ! $isShown) {
            return null;
        }

        try {
            $path = $model->path();
        } catch (Throwable) {
            $path = null;
        }

        return array_filter([
            'type' => $model instanceof Page ? 'page' : 'entry',
            'content_type' => $model instanceof Entry ? $model->contentType?->handle : null,
            'id' => $model->id,
            'locale' => $model->locale,
            'path' => $path,
            'published' => $isShown,
        ], fn ($v) => $v !== null);
    }

    /** Send what changed in this request. A failure is reported, never shown. */
    public static function send(): void
    {
        $changes = self::$pending;
        self::$pending = [];

        if ($changes === []) {
            return;
        }

        $body = (string) json_encode([
            'event' => 'content.changed',
            'site' => rtrim((string) (Setting::get('site.url') ?: config('app.url')), '/'),
            'changes' => array_values(array_unique($changes, SORT_REGULAR)),
            'sent_at' => now()->toIso8601String(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $headers = ['X-ZeeMS-Event' => 'content.changed'];
        if ($secret = self::secret()) {
            $headers['X-ZeeMS-Signature'] = 'sha256='.hash_hmac('sha256', $body, $secret);
        }

        foreach (Api::webhooks() as $url) {
            try {
                Http::timeout(10)->withHeaders($headers)->withBody($body, 'application/json')->post($url)->throw();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    public static function secret(): ?string
    {
        $secret = Setting::get('api.webhook_secret');

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    /** For tests. */
    public static function reset(): void
    {
        self::$pending = [];
    }
}
