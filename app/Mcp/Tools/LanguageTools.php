<?php

namespace App\Mcp\Tools;

use App\Auth\Permission;
use App\Content\EntryInput;
use App\Languages\Language;
use App\Languages\Languages;
use App\Mcp\Context;
use App\Mcp\Registry;
use App\Mcp\Review;
use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Models\Entry;
use App\Models\Page;
use App\Pages\PageInput;
use App\Plugins\Hooks;
use Illuminate\Support\Facades\Gate;

/**
 * The site's languages, and translations of pages and entries. See
 * docs/FLERSPRAK.md.
 */
final class LanguageTools
{
    public static function register(Registry $registry): void
    {
        $registry->add(Tool::make('list_languages')
            ->title('List languages')
            ->description('The languages the site is published in: the main one (no prefix in its addresses) and the others (/en/…), and which are published.')
            ->readOnly()
            ->handle(fn () => self::describe()));

        $registry->add(Tool::make('create_translation')
            ->title('Translate a page or entry')
            ->description('Create a page or entry in another language, as a translation of an existing one: they are linked, so visitors and search engines can switch between them. Give the translated title, content and SEO fields; what you leave out is copied from the source. It is created as a draft, or sent for review if you ask to publish and changes by AI need review.')
            ->input([
                'page_id' => ['type' => 'integer', 'description' => 'The page to translate.'],
                'entry_id' => ['type' => 'integer', 'description' => 'Or the entry to translate.'],
                'locale' => ['type' => 'string', 'maxLength' => 12, 'description' => 'The language to translate into: a code from list_languages.'],
                'title' => ['type' => 'string', 'maxLength' => 255],
                'slug' => ['type' => 'string', 'maxLength' => 190, 'description' => 'The address in the new language, in that language (e.g. "about-us" for "om-oss"). Made from the title when left out.'],
                'blocks' => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => 'The translated blocks. Keep the source\'s structure: the same types in the same order.'],
                'markdown' => ['type' => 'string', 'description' => 'The content as Markdown, instead of blocks.'],
                'fields' => ['type' => 'object', 'description' => 'For entries: the translated fields by key. Leave out fields that need no translation (dates, prices, links), they are copied.'],
                'meta_title' => ['type' => ['string', 'null'], 'maxLength' => 255],
                'meta_description' => ['type' => ['string', 'null'], 'maxLength' => 500, 'description' => 'Written for searchers in that language, not translated word for word.'],
                'status' => ['type' => 'string', 'enum' => [Page::STATUS_DRAFT, Page::STATUS_REVIEW, Page::STATUS_PUBLISHED]],
            ], ['locale', 'title'])
            ->permission(Permission::PAGES_CREATE)
            ->handle(function (array $args, Context $context) {
                $language = Languages::find((string) $args['locale']);

                if ($language === null) {
                    PageTools::checkLocale((string) $args['locale']);
                }

                if (isset($args['page_id'])) {
                    return self::translatePage(Page::query()->findOrFail($args['page_id']), $language, $args, $context);
                }

                if (isset($args['entry_id'])) {
                    return self::translateEntry(Entry::query()->with('contentType')->findOrFail($args['entry_id']), $language, $args, $context);
                }

                throw new ToolError(__('admin.ai.errors.translation_source'));
            }));

        $registry->add(Tool::make('mark_translation_up_to_date')
            ->title('Mark a translation as up to date')
            ->description('After translating what changed in the source (see "source_changes" in get_page or get_entry), mark the translation as up to date, so it is no longer shown as possibly out of date.')
            ->input(['page_id' => ['type' => 'integer'], 'entry_id' => ['type' => 'integer']])
            ->permission(Permission::PAGES_CREATE)
            ->handle(function (array $args, Context $context) {
                $model = match (true) {
                    isset($args['page_id']) => Page::query()->findOrFail($args['page_id']),
                    isset($args['entry_id']) => Entry::query()->with('contentType')->findOrFail($args['entry_id']),
                    default => throw new ToolError(__('admin.ai.errors.translation_source')),
                };
                $context->subject($model instanceof Page ? 'page' : 'entry', $model->id);
                Gate::forUser($context->user)->authorize('update', $model);
                $model->markUpToDate();

                return ['id' => $model->id, 'outdated' => $model->isOutdated()];
            }));
    }

    /** For list_languages and zeems://languages. */
    public static function describe(): array
    {
        return [
            'main' => Languages::defaultCode(),
            'languages' => array_values(array_map(fn (Language $l) => [
                'code' => $l->code,
                'name' => $l->name,
                'hreflang' => $l->hreflang(),
                'main' => $l->isDefault,
                'published' => $l->published,
                'home' => $l->url('/'),
                'domain' => $l->domain,
                'direction' => $l->direction(),
                'pages' => Page::query()->where('locale', $l->code)->count(),
                'entries' => Entry::query()->where('locale', $l->code)->count(),
            ], Languages::all())),
            'note' => 'Each page and entry is in one language. Translations of the same thing are linked: get_page and get_entry list them under "translations". Translate with create_translation. A translation whose source changed since is "outdated"; get_page and get_entry show the "source_changes", and mark_translation_up_to_date clears it.',
        ];
    }

    private static function translatePage(Page $source, Language $language, array $args, Context $context): array
    {
        self::checkTarget($source, $language);
        $context->subject('page', $source->id);

        $copy = $source->newTranslation($language->code);
        [$status, $note] = self::status($args, $context);
        $input = PageTools::input($args) + PageTools::current($copy);
        $input['status'] = $status;
        $input['locale'] = $language->code;

        if (! isset($args['slug'])) {
            unset($input['slug']); // Made from the translated title.
        }

        $data = PageInput::validate($input, $context->user);
        $page = Page::create($data + $copy->only(['translation_group', 'translated_from_id', 'source_updated_at', 'source_snapshot'])
            + ['author_id' => $context->user->id]);
        app(Hooks::class)->fire('translation.created', $page, $source);
        $context->subject('page', $page->id);

        if ($note) {
            $context->proposed($note);
        }

        return array_filter(['page' => PageTools::details($page->fresh()), 'note' => $note]);
    }

    private static function translateEntry(Entry $source, Language $language, array $args, Context $context): array
    {
        self::checkTarget($source, $language);
        $context->subject('entry', $source->id);
        $type = $source->contentType;

        if (! $type->isTranslatable()) {
            throw new ToolError(__('admin.ai.errors.not_translatable', ['type' => $type->name_plural]));
        }

        $copy = $source->newTranslation($language->code);
        [$input, $note] = EntryTools::input($args, $context, null);
        $input += EntryTools::current($copy);
        // Fields not given stay as in the source: dates, prices and links rarely need translating.
        $input['fields'] = (array) ($args['fields'] ?? []) + (array) $source->fields;
        $input['locale'] = $language->code;

        if (! isset($args['slug'])) {
            unset($input['slug']);
        }

        $data = EntryInput::validate($input, $context->user, $type);
        $entry = $type->entries()->create($data + $copy->only(['translation_group', 'translated_from_id', 'source_updated_at', 'source_snapshot'])
            + ['author_id' => $context->user->id]);
        app(Hooks::class)->fire('translation.created', $entry, $source);
        $context->subject('entry', $entry->id);

        if ($note) {
            $context->proposed($note);
        }

        return array_filter(['entry' => EntryTools::details($entry->setRelation('contentType', $type)), 'note' => $note]);
    }

    private static function checkTarget(Page|Entry $source, Language $language): void
    {
        if ($source->locale === $language->code) {
            throw new ToolError(__('admin.ai.errors.same_language', ['name' => $language->name]));
        }

        if ($existing = $source->translation($language->code)) {
            throw new ToolError(__('admin.ai.errors.already_translated', ['name' => $language->name, 'id' => $existing->id]));
        }
    }

    /** @return array{string, ?string} The status to save, and a note when publishing becomes review. */
    private static function status(array $args, Context $context): array
    {
        $status = $args['status'] ?? Page::STATUS_DRAFT;

        if ($status === Page::STATUS_PUBLISHED && (Review::required() || $context->user->cannot(Permission::PAGES_PUBLISH))) {
            return [Page::STATUS_REVIEW, __('admin.ai.sent_for_review')];
        }

        return [$status, null];
    }
}
