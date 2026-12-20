<?php

namespace App\Mcp;

use App\Models\Page;
use App\Models\Setting;

/**
 * Whether what an AI assistant does to published pages waits for a person.
 * On by default: changes to a published or scheduled page become a
 * proposal, and a page the assistant wants to publish is sent for review.
 */
final class Review
{
    public static function required(): bool
    {
        return (bool) Setting::get('ai.review_published', true);
    }

    /** The page is live, or scheduled to go live. */
    public static function guards(Page $page): bool
    {
        return self::required() && $page->status === Page::STATUS_PUBLISHED;
    }
}
