<?php

namespace App\Mcp\Library;

use App\Auth\Permission;
use App\Mcp\Prompt;
use App\Mcp\Registry;
use App\Models\Setting;

/** Ready-made tasks an AI client can offer. */
final class Prompts
{
    public static function register(Registry $registry): void
    {
        $language = fn () => config('zeems.locales')[Setting::get('site.locale', 'en')] ?? 'English';

        $registry->addPrompt(Prompt::make('write_page')
            ->title('Write a page')
            ->description('Write a new page about a topic, with headings, a meta description and good structure for search engines.')
            ->argument('topic', 'What the page is about.', true)
            ->argument('audience', 'Who it is for.')
            ->argument('notes', 'Facts, links or wishes to include.')
            ->permission(Permission::PAGES_CREATE)
            ->build(fn (array $args) => implode("\n\n", array_filter([
                "Write a new page for the website about: {$args['topic']}.",
                isset($args['audience']) ? "It is for: {$args['audience']}." : null,
                isset($args['notes']) ? "Include: {$args['notes']}" : null,
                'First read zeems://site and zeems://blocks, and look at a few existing pages with list_pages and get_page to match their tone and structure.',
                "Write in {$language()}. Use H2 and H3 heading blocks (the title is the H1), short paragraphs in text blocks, and a FAQ block if questions fit. Give it a meta description of about 150 characters.",
                'Create it with create_page as a draft, then tell me its title, address and a short summary, and ask whether to publish it.',
            ]))));

        $registry->addPrompt(Prompt::make('improve_meta_descriptions')
            ->title('Improve meta descriptions')
            ->description('Write meta descriptions for published pages that have none.')
            ->argument('limit', 'How many pages at most (default 10).')
            ->permission(Permission::PAGES_CREATE)
            ->build(fn (array $args) => implode("\n\n", [
                'Use seo_report to find published pages without a meta description (at most '.((int) ($args['limit'] ?? 10) ?: 10).').',
                "For each, read it with get_page and write a meta description in {$language()}: about 150 characters, specific to the page, with its main keyword, inviting a click. Save it with update_page.",
                'Changes to published pages may be saved as proposals for review; that is fine. At the end, list each page with its new description, and say which ones wait for review.',
            ])));

        $registry->addPrompt(Prompt::make('summarize_traffic')
            ->title('Summarize the traffic')
            ->description('A short summary of the site\'s visitors over the last week, with what stands out.')
            ->argument('days', 'The number of days: 7, 28 or 90 (default 7).')
            ->permission(Permission::ANALYTICS_VIEW)
            ->build(fn (array $args) => implode("\n\n", [
                'Use analytics_report with days = '.(in_array((int) ($args['days'] ?? 7), [7, 28, 90], true) ? (int) $args['days'] : 7).'.',
                "Summarize in {$language()} for the site's owner, in a few short paragraphs: how many visitors and how that compares with the period before, the top pages, where visitors come from, devices, and the most clicked buttons.",
                'Point out what changed the most and suggest one or two things to do about it. Use plain words and round numbers.',
            ])));
    }
}
