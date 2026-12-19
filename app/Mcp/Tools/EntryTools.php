<?php

namespace App\Mcp\Tools;

use App\Auth\Permission;
use App\Blocks\BlockRenderer;
use App\Content\EntryInput;
use App\Mcp\Context;
use App\Mcp\Registry;
use App\Mcp\Review;
use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;
use App\Models\Proposal;
use Illuminate\Support\Facades\Gate;

/**
 * Entries of content types (events, products, news …), with the same rules
 * as pages: changes to published entries become proposals while changes by
 * AI need review.
 */
final class EntryTools
{
    public static function register(Registry $registry): void
    {
        $fields = [
            'title' => ['type' => 'string', 'maxLength' => 255],
            'slug' => ['type' => 'string', 'maxLength' => 190, 'description' => 'The last part of the address. Made from the title when left out.'],
            'fields' => ['type' => 'object', 'description' => 'The content type\'s fields by key, as list_content_types describes them. Fields left out are emptied when creating, and kept when changing.'],
            'blocks' => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => 'Content blocks, as for pages (only for types with blocks).'],
            'markdown' => ['type' => 'string', 'description' => 'The content as Markdown instead of blocks.'],
            'status' => ['type' => 'string', 'enum' => [Page::STATUS_DRAFT, Page::STATUS_REVIEW, Page::STATUS_PUBLISHED]],
            'published_at' => ['type' => ['string', 'null'], 'description' => 'ISO 8601. A future date schedules it.'],
            'meta_title' => ['type' => ['string', 'null'], 'maxLength' => 255],
            'meta_description' => ['type' => ['string', 'null'], 'maxLength' => 500],
            'canonical_url' => ['type' => ['string', 'null']],
            'noindex' => ['type' => 'boolean'],
            'og_image' => ['type' => ['string', 'null']],
        ];

        $registry->add(Tool::make('list_content_types')
            ->title('List content types')
            ->description('The kinds of content besides pages (news, events, products …), with their fields. Read this before creating entries.')
            ->permission(Permission::PAGES_CREATE)
            ->readOnly()
            ->handle(fn () => ['content_types' => array_map(fn (ContentType $t) => self::describe($t), array_values(ContentType::cached()))]));

        $registry->add(Tool::make('list_entries')
            ->title('List entries')
            ->description('Entries of a content type, newest changes first.')
            ->input([
                'type' => ['type' => 'string', 'description' => 'The content type\'s handle, e.g. "event".'],
                'status' => ['type' => 'string', 'enum' => ['all', 'draft', 'review', 'published']],
                'search' => ['type' => 'string', 'maxLength' => 100],
                'locale' => ['type' => 'string', 'maxLength' => 12, 'description' => 'Only entries in this language (a code from list_languages). Default: every language.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200],
                'offset' => ['type' => 'integer', 'minimum' => 0],
            ], ['type'])
            ->permission(Permission::PAGES_CREATE)
            ->readOnly()
            ->handle(function (array $args) {
                $type = self::type($args['type']);
                $status = $args['status'] ?? 'all';
                $query = $type->entries()->with('author')
                    ->when($args['locale'] ?? null, fn ($q, $locale) => $q->where('locale', $locale))
                    ->when($status === 'draft', fn ($q) => $q->where('status', Page::STATUS_DRAFT))
                    ->when($status === 'review', fn ($q) => $q->where('status', Page::STATUS_REVIEW))
                    ->when($status === 'published', fn ($q) => $q->published())
                    ->when($args['search'] ?? null, fn ($q, $s) => $q->where('title', 'like', "%{$s}%"));

                return [
                    'total' => (clone $query)->count(),
                    'entries' => $query->orderByDesc('updated_at')->offset($args['offset'] ?? 0)->limit($args['limit'] ?? 50)->get()
                        ->map(fn (Entry $e) => self::summary($e->setRelation('contentType', $type)))->all(),
                ];
            }));

        $registry->add(Tool::make('get_entry')
            ->title('Get an entry')
            ->description('An entry with all its fields and blocks.')
            ->input(['id' => ['type' => 'integer']], ['id'])
            ->permission(Permission::PAGES_CREATE)
            ->readOnly()
            ->handle(function (array $args, Context $context) {
                $entry = Entry::query()->with('contentType')->findOrFail($args['id']);
                $context->subject('entry', $entry->id);

                return self::details($entry);
            }));

        $registry->add(Tool::make('create_entry')
            ->title('Create an entry')
            ->description('Create an entry of a content type. A request to publish is sent for review when changes by AI need review, or when your role cannot publish.')
            ->input([
                'type' => ['type' => 'string', 'description' => 'The content type\'s handle.'],
                'locale' => ['type' => 'string', 'maxLength' => 12, 'description' => 'The entry\'s language (a code from list_languages). Default: the main language. To translate an existing entry, use create_translation.'],
            ] + $fields, ['type', 'title'])
            ->permission(Permission::PAGES_CREATE)
            ->handle(function (array $args, Context $context) {
                $type = self::type($args['type']);
                [$input, $note] = self::input($args, $context, null);
                PageTools::checkLocale($args['locale'] ?? null);
                $input['locale'] = $args['locale'] ?? null;
                $entry = $type->entries()->create(EntryInput::validate($input + ['status' => Page::STATUS_DRAFT], $context->user, $type) + ['author_id' => $context->user->id]);
                $context->subject('entry', $entry->id);

                if ($note) {
                    $context->proposed($note);
                }

                return array_filter(['entry' => self::details($entry->setRelation('contentType', $type)), 'note' => $note]);
            }));

        $registry->add(Tool::make('update_entry')
            ->title('Change an entry')
            ->description('Change some of an entry\'s fields; the others stay as they are. "fields" is merged with the current values. Changes to a published entry may be saved as a proposal for a person to review: the result says so.')
            ->input(['id' => ['type' => 'integer'], 'note' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Why, for the person who reviews the change.']] + $fields, ['id'])
            ->permission(Permission::PAGES_CREATE)
            ->handle(function (array $args, Context $context) {
                $entry = Entry::query()->with('contentType')->findOrFail($args['id']);
                $type = $entry->contentType;
                $context->subject('entry', $entry->id);
                Gate::forUser($context->user)->authorize('update', $entry);

                [$input, $note] = self::input($args, $context, $entry);
                $input['fields'] = array_merge((array) $entry->fields, (array) ($input['fields'] ?? []));
                $data = EntryInput::validate($input + self::current($entry), $context->user, $type, $entry);

                // Published: saved as a proposal for a person to apply, as for pages.
                if (Review::required() && $entry->status === Page::STATUS_PUBLISHED) {
                    $proposal = Proposal::create([
                        'entry_id' => $entry->id,
                        'user_id' => $context->user->id,
                        'access_token_id' => $context->token?->id,
                        'changes' => self::storable($data),
                        'note' => $args['note'] ?? null,
                    ]);
                    $proposal->setRelation('entry', $entry);

                    if ($proposal->diff() === []) {
                        $proposal->delete();

                        return ['entry' => self::details($entry), 'note' => __('admin.ai.no_changes')];
                    }

                    $context->proposed(__('admin.ai.proposed'));

                    return ['proposal_id' => $proposal->id, 'changed_fields' => array_keys($proposal->diff()), 'note' => __('admin.ai.proposed')];
                }

                $entry->update($data);

                if ($note) {
                    $context->proposed($note);
                }

                return array_filter(['entry' => self::details($entry->fresh()->setRelation('contentType', $type)), 'note' => $note]);
            }));

        $registry->add(Tool::make('delete_entry')
            ->title('Delete an entry')
            ->input(['id' => ['type' => 'integer']], ['id'])
            ->permission(Permission::PAGES_CREATE)
            ->destructive()
            ->handle(function (array $args, Context $context) {
                $entry = Entry::query()->findOrFail($args['id']);
                $context->subject('entry', $entry->id);
                Gate::forUser($context->user)->authorize('delete', $entry);

                if (Review::guards(new Page(['status' => $entry->status]))) {
                    throw ToolError::denied(__('admin.ai.errors.delete_published'));
                }

                $entry->delete();

                return ['deleted' => true, 'id' => $args['id']];
            }));
    }

    /** A content type for AI assistants: what to fill in. */
    public static function describe(ContentType $type): array
    {
        return [
            'handle' => $type->handle,
            'name' => $type->name,
            'name_plural' => $type->name_plural,
            'address' => $type->hasArchive() ? $type->url() : null,
            'entry_address' => url('/'.$type->prefix.'/{slug}'),
            'has_blocks' => $type->hasBlocks(),
            'schema_type' => $type->setting('schema_type'),
            'entries' => $type->entries()->count(),
            'fields' => array_map(fn ($field) => array_filter($field->toArray() + [
                'json_schema' => $field->jsonSchema(),
                // Categories and tags in use, to reuse rather than invent new ones.
                'values_in_use' => $field->type === 'tags' ? $type->usedTerms($field) : null,
            ], fn ($v) => $v !== null), $type->fieldList()),
        ];
    }

    public static function type(string $handle): ContentType
    {
        foreach (ContentType::cached() as $type) {
            if ($type->handle === $handle) {
                return $type;
            }
        }

        throw new ToolError(__('admin.ai.errors.unknown_type', ['type' => $handle, 'types' => implode(', ', array_map(fn ($t) => $t->handle, ContentType::cached())) ?: '–']));
    }

    /** @return array{array<string, mixed>, ?string} The editor's fields, and a note when publishing becomes review. */
    public static function input(array $args, Context $context, ?Entry $entry): array
    {
        if (array_key_exists('markdown', $args)) {
            $args['blocks'] = BlockRenderer::fromMarkdown($args['markdown']);
        }

        $input = array_intersect_key($args, array_flip(EntryInput::FIELDS));
        $note = null;

        if (($input['status'] ?? null) === Page::STATUS_PUBLISHED && $entry?->status !== Page::STATUS_PUBLISHED
            && (Review::required() || $context->user->cannot(Permission::PAGES_PUBLISH))) {
            $input['status'] = Page::STATUS_REVIEW;
            $note = __('admin.ai.sent_for_review');
        }

        return [$input, $note];
    }

    public static function current(Entry $entry): array
    {
        return [
            'title' => $entry->title,
            'slug' => $entry->slug,
            'status' => $entry->status,
            'published_at' => $entry->published_at?->toIso8601String(),
            'blocks' => $entry->blocks ?? [],
            'meta_title' => $entry->meta_title,
            'meta_description' => $entry->meta_description,
            'canonical_url' => $entry->canonical_url,
            'noindex' => (bool) $entry->noindex,
            'og_image' => $entry->og_image,
        ];
    }

    /** @return array<string, mixed> */
    private static function storable(array $data): array
    {
        if (($data['published_at'] ?? null) instanceof \DateTimeInterface) {
            $data['published_at'] = $data['published_at']->format(DATE_ATOM);
        }

        return $data;
    }

    private static function summary(Entry $entry): array
    {
        return [
            'id' => $entry->id,
            'locale' => $entry->locale,
            'type' => $entry->contentType->handle,
            'title' => $entry->title,
            'path' => $entry->path(),
            'url' => $entry->url(),
            'status' => $entry->displayStatus(),
            'author' => $entry->author?->name,
            'updated_at' => $entry->updated_at?->toIso8601String(),
        ];
    }

    public static function details(Entry $entry): array
    {
        return self::summary($entry) + [
            'slug' => $entry->slug,
            'published_at' => $entry->published_at?->toIso8601String(),
            'fields' => (array) $entry->fields,
            'blocks' => $entry->blocks ?? [],
            'meta_title' => $entry->meta_title,
            'meta_description' => $entry->meta_description,
            'canonical_url' => $entry->canonical_url,
            'noindex' => (bool) $entry->noindex,
            'og_image' => $entry->og_image,
            'translations' => PageTools::translations($entry),
            'translated_from_id' => $entry->translated_from_id,
            'outdated' => $entry->isOutdated(),
            'source_changes' => $entry->isOutdated() ? $entry->sourceChanges() : null,
            'pending_proposals' => Proposal::query()->pending()->where('entry_id', $entry->id)->get()
                ->map(fn (Proposal $p) => ['id' => $p->id, 'fields' => array_keys($p->setRelation('entry', $entry)->diff()), 'created_at' => $p->created_at->toIso8601String()])->all(),
            'admin_url' => route('admin.entries.edit', [$entry->contentType, $entry]),
        ];
    }
}
