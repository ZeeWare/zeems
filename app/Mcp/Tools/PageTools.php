<?php

namespace App\Mcp\Tools;

use App\Auth\Permission;
use App\Blocks\BlockRegistry;
use App\Blocks\BlockRenderer;
use App\Mcp\Context;
use App\Mcp\Registry;
use App\Mcp\Review;
use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Models\Page;
use App\Models\PageProposal;
use App\Pages\PageInput;
use Illuminate\Support\Facades\Gate;

/** Pages and their blocks, with the same rules as the editor in the admin. */
final class PageTools
{
    public static function register(Registry $registry): void
    {
        $fields = [
            'title' => ['type' => 'string', 'maxLength' => 255, 'description' => 'The page title, shown as its H1.'],
            'slug' => ['type' => 'string', 'maxLength' => 190, 'description' => 'The address: lower-case letters, digits and hyphens. Made from the title when left out. Changing it adds a redirect from the old address.'],
            'blocks' => ['type' => 'array', 'description' => 'The content, as blocks: [{"type": "heading", "data": {"text": "…", "level": 2}}, …]. See list_block_types or zeems://blocks. Replaces all blocks.', 'items' => ['type' => 'object']],
            'markdown' => ['type' => 'string', 'description' => 'The content as Markdown, instead of blocks: becomes one text block.'],
            'status' => ['type' => 'string', 'enum' => [Page::STATUS_DRAFT, Page::STATUS_REVIEW, Page::STATUS_PUBLISHED], 'description' => 'draft, review (ask an editor to publish) or published.'],
            'published_at' => ['type' => ['string', 'null'], 'description' => 'When it goes live (ISO 8601). A future date schedules it.'],
            'is_home' => ['type' => 'boolean', 'description' => 'Use as the home page.'],
            'meta_title' => ['type' => ['string', 'null'], 'maxLength' => 255, 'description' => 'SEO title. Default: the title and the site name.'],
            'meta_description' => ['type' => ['string', 'null'], 'maxLength' => 500, 'description' => 'Shown under the title in search results; about 150 characters.'],
            'canonical_url' => ['type' => ['string', 'null'], 'description' => 'Only if the content also lives at another address.'],
            'noindex' => ['type' => 'boolean', 'description' => 'Hide from search engines.'],
            'og_image' => ['type' => ['string', 'null'], 'description' => 'Image for social media (URL), 1200 × 630 px.'],
        ];

        $registry->add(Tool::make('list_pages')
            ->title('List pages')
            ->description('List the site\'s pages, newest changes first, with their status and address.')
            ->input([
                'status' => ['type' => 'string', 'enum' => ['all', 'draft', 'review', 'published', 'scheduled'], 'description' => 'Default: all.'],
                'search' => ['type' => 'string', 'maxLength' => 100, 'description' => 'Words in the title or address.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200],
                'offset' => ['type' => 'integer', 'minimum' => 0],
            ])
            ->permission(Permission::PAGES_CREATE)
            ->readOnly()
            ->handle(function (array $args) {
                $status = $args['status'] ?? 'all';
                $query = Page::query()->with('author')
                    ->when($status === 'draft', fn ($q) => $q->where('status', Page::STATUS_DRAFT))
                    ->when($status === 'review', fn ($q) => $q->where('status', Page::STATUS_REVIEW))
                    ->when($status === 'published', fn ($q) => $q->published())
                    ->when($status === 'scheduled', fn ($q) => $q->where('status', Page::STATUS_PUBLISHED)->where('published_at', '>', now()))
                    ->when($args['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('title', 'like', "%{$s}%")->orWhere('slug', 'like', "%{$s}%")));

                $total = (clone $query)->count();
                $pages = $query->orderByDesc('is_home')->orderByDesc('updated_at')
                    ->offset($args['offset'] ?? 0)->limit($args['limit'] ?? 50)->get();
                $proposals = PageProposal::query()->pending()->whereIn('page_id', $pages->pluck('id'))->pluck('page_id')->flip();

                return [
                    'total' => $total,
                    'pages' => $pages->map(fn (Page $p) => self::summary($p) + ['has_pending_proposal' => isset($proposals[$p->id])])->all(),
                ];
            }));

        $registry->add(Tool::make('get_page')
            ->title('Get a page')
            ->description('A page with all its fields and blocks, by id or by path ("/about").')
            ->input([
                'id' => ['type' => 'integer'],
                'path' => ['type' => 'string', 'maxLength' => 200],
            ])
            ->permission(Permission::PAGES_CREATE)
            ->readOnly()
            ->handle(function (array $args, Context $context) {
                $page = self::find($args);
                $context->subject('page', $page->id);

                return self::details($page);
            }));

        $registry->add(Tool::make('create_page')
            ->title('Create a page')
            ->description('Create a page. Without the right to publish, or when changes by AI need review, a page you ask to publish is sent for review instead.')
            ->input($fields, ['title'])
            ->permission(Permission::PAGES_CREATE)
            ->handle(function (array $args, Context $context) {
                $user = $context->user;
                $input = self::input($args) + ['status' => Page::STATUS_DRAFT];
                $note = null;

                if ($input['status'] === Page::STATUS_PUBLISHED && (Review::required() || $user->cannot(Permission::PAGES_PUBLISH))) {
                    $input['status'] = Page::STATUS_REVIEW;
                    $note = __('admin.ai.sent_for_review');
                }

                $page = Page::create(PageInput::validate($input, $user) + ['author_id' => $user->id]);
                $context->subject('page', $page->id);

                if ($note) {
                    $context->proposed($note);
                }

                return array_filter(['page' => self::details($page), 'note' => $note]);
            }));

        $registry->add(Tool::make('update_page')
            ->title('Change a page')
            ->description('Change some of a page\'s fields; the others stay as they are. Changes to a published page may be saved as a proposal for a person to review: the result says so.')
            ->input(['id' => ['type' => 'integer'], 'note' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Why, for the person who reviews the change.']] + $fields, ['id'])
            ->permission(Permission::PAGES_CREATE)
            ->handle(function (array $args, Context $context) {
                $user = $context->user;
                $page = Page::query()->findOrFail($args['id']);
                $context->subject('page', $page->id);
                Gate::forUser($user)->authorize('update', $page);

                $input = self::input($args) + self::current($page);
                $note = null;

                // Not live yet, and asked to publish: send it for review instead, when that is the rule.
                if (($args['status'] ?? null) === Page::STATUS_PUBLISHED && $page->status !== Page::STATUS_PUBLISHED
                    && (Review::required() || $user->cannot(Permission::PAGES_PUBLISH))) {
                    $input['status'] = Page::STATUS_REVIEW;
                    $note = __('admin.ai.sent_for_review');
                }

                $data = PageInput::validate($input, $user, $page);

                if (Review::guards($page)) {
                    $proposal = PageProposal::create([
                        'page_id' => $page->id,
                        'user_id' => $user->id,
                        'access_token_id' => $context->token?->id,
                        'changes' => self::storable($data),
                        'note' => $args['note'] ?? null,
                    ]);

                    if ($proposal->diff() === []) {
                        $proposal->delete();

                        return ['page' => self::details($page), 'note' => __('admin.ai.no_changes')];
                    }

                    $context->proposed(__('admin.ai.proposed'));

                    return ['proposal_id' => $proposal->id, 'changed_fields' => array_keys($proposal->diff()), 'note' => __('admin.ai.proposed')];
                }

                $page->update($data);

                if ($note) {
                    $context->proposed($note);

                    return ['page' => self::details($page->fresh()), 'note' => $note];
                }

                return ['page' => self::details($page->fresh())];
            }));

        $registry->add(Tool::make('delete_page')
            ->title('Delete a page')
            ->description('Delete a page. Published pages cannot be deleted by AI while changes by AI need review.')
            ->input(['id' => ['type' => 'integer']], ['id'])
            ->permission(Permission::PAGES_CREATE)
            ->destructive()
            ->handle(function (array $args, Context $context) {
                $page = Page::query()->findOrFail($args['id']);
                $context->subject('page', $page->id);
                Gate::forUser($context->user)->authorize('delete', $page);

                if (Review::guards($page)) {
                    throw ToolError::denied(__('admin.ai.errors.delete_published'));
                }

                $page->delete();

                return ['deleted' => true, 'id' => $args['id']];
            }));

        $registry->add(Tool::make('list_block_types')
            ->title('List block types')
            ->description('The kinds of blocks a page can contain, with their fields. Use them in the "blocks" of create_page and update_page.')
            ->permission(Permission::PAGES_CREATE)
            ->readOnly()
            ->handle(fn () => self::blockTypes()));
    }

    /** What pages are made of: for list_block_types and zeems://blocks. */
    public static function blockTypes(): array
    {
        return [
            'format' => 'A page\'s "blocks" is a list of {"type": "<type>", "data": {<field>: <value>}}. An "id" is optional and kept when given. Fields of kind "items" hold a list of objects with the item fields. Image fields take a path from the media library ("/media/…") or a URL.',
            'types' => app(BlockRegistry::class)->editorSchema(),
        ];
    }

    /** @return array<string, mixed> */
    public static function summary(Page $page): array
    {
        return [
            'id' => $page->id,
            'title' => $page->title,
            'path' => $page->path(),
            'url' => $page->url(),
            'status' => $page->displayStatus(),
            'is_home' => $page->is_home,
            'author' => $page->author?->name,
            'updated_at' => $page->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function details(Page $page): array
    {
        return self::summary($page) + [
            'slug' => $page->slug,
            'published_at' => $page->published_at?->toIso8601String(),
            'meta_title' => $page->meta_title,
            'meta_description' => $page->meta_description,
            'canonical_url' => $page->canonical_url,
            'noindex' => (bool) $page->noindex,
            'og_image' => $page->og_image,
            'blocks' => $page->blocks ?? [],
            'pending_proposals' => PageProposal::query()->pending()->where('page_id', $page->id)->get()
                ->map(fn (PageProposal $p) => ['id' => $p->id, 'fields' => array_keys($p->diff()), 'created_at' => $p->created_at->toIso8601String()])->all(),
            'admin_url' => route('admin.pages.edit', $page),
        ];
    }

    private static function find(array $args): Page
    {
        if (isset($args['id'])) {
            return Page::query()->findOrFail($args['id']);
        }

        $path = trim((string) ($args['path'] ?? ''), '/ ');

        return ($path === '' ? Page::query()->where('is_home', true) : Page::query()->where('slug', $path))->firstOr(
            fn () => throw new ToolError(__('admin.ai.errors.not_found')),
        );
    }

    /** The arguments as the editor's fields. */
    private static function input(array $args): array
    {
        if (array_key_exists('markdown', $args)) {
            $args['blocks'] = BlockRenderer::fromMarkdown($args['markdown']);
        }

        return array_intersect_key($args, array_flip(PageInput::FIELDS));
    }

    /** @return array<string, mixed> The page's fields as the editor would send them. */
    private static function current(Page $page): array
    {
        return [
            'title' => $page->title,
            'slug' => $page->slug,
            'blocks' => $page->blocks ?? [],
            'status' => $page->status,
            'published_at' => $page->published_at?->toIso8601String(),
            'is_home' => $page->is_home,
            'meta_title' => $page->meta_title,
            'meta_description' => $page->meta_description,
            'canonical_url' => $page->canonical_url,
            'noindex' => (bool) $page->noindex,
            'og_image' => $page->og_image,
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
}
