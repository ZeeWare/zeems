<?php

namespace App\Mcp\Library;

use App\Auth\Permission;
use App\Languages\Languages;
use App\Mcp\Prompt;
use App\Mcp\Registry;

/** Ready-made tasks an AI client can offer. */
final class Prompts
{
    public static function register(Registry $registry): void
    {
        $language = fn () => Languages::default()->name;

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

        $registry->addPrompt(Prompt::make('translate_page')
            ->title('Translate a page')
            ->description('Translate a page or entry into another of the site\'s languages, with its own address and SEO fields.')
            ->argument('page', 'The page to translate: its id or path ("/about"). For an entry, write "entry 12".', true)
            ->argument('language', 'The language to translate into: its code or name (see zeems://languages).', true)
            ->permission(Permission::PAGES_CREATE)
            ->build(fn (array $args) => implode("\n\n", [
                "Translate {$args['page']} into {$args['language']}.",
                'First read zeems://languages to find the language\'s code, then read the source with get_page (by id or path) or get_entry. If it already has a translation into that language (see "translations"), stop and tell me.',
                'Translate the title and every block, keeping the blocks\' structure: the same types in the same order, with the same images and links. Write naturally for readers of that language, not word for word. Give it an address (slug) in that language.',
                'Write a new meta title and meta description for searchers in that language, about 150 characters, with the keywords they would use. For entries, translate the text fields and leave dates, numbers and links as they are.',
                'Create it with create_translation as a draft. Then tell me its title and address, and ask whether to publish it.',
            ])));

        $registry->addPrompt(Prompt::make('missing_translations')
            ->title('What needs translating?')
            ->description('List the pages and entries that are missing in one of the site\'s languages.')
            ->permission(Permission::PAGES_CREATE)
            ->build(fn () => implode("\n\n", [
                'Read zeems://languages. For each language other than the main one, compare list_pages (and list_entries for each content type in zeems://content-types) with locale set to that language against the main language: a page whose "translations" lacks the language is missing there.',
                'Also list translations marked "outdated": their source changed since they were translated.',
                'List what is missing per language, the most visited or most important pages first (use analytics_report if you may), and ask which ones I want you to translate with create_translation.',
            ])));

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

        $registry->addPrompt(Prompt::make('improve_search_results')
            ->title('Do better in Google')
            ->description('Use Search Console to find pages that are shown in Google but seldom chosen, and improve their titles and descriptions.')
            ->argument('limit', 'How many pages at most (default 5).')
            ->permission(Permission::ANALYTICS_VIEW)
            ->build(fn (array $args) => implode("\n\n", [
                'Use search_console_report (28 days) and look at its "opportunities": searches where a page is shown often but in position 4–20. Pick at most '.((int) ($args['limit'] ?? 5) ?: 5).' pages, the most shown first.',
                'For each, read the page with get_page (find it by its path), and search_console_report with its url to see every search it is shown for.',
                "Write in the page's language a meta title (at most 60 characters) and a meta description (about 150 characters) that answer those searches plainly and make the page worth choosing, without promising what it does not have. Suggest a heading or a paragraph if the page lacks what the searches ask for.",
                'Save the titles and descriptions with update_page; changes to published pages may wait for review. At the end, list each page with its searches, the old and the new title and description, and what you would add to the page.',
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
