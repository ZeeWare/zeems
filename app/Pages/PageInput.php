<?php

namespace App\Pages;

use App\Auth\Permission;
use App\Blocks\BlockRenderer;
use App\Languages\Languages;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Checks a page's fields, for the editor in the admin and for AI assistants
 * through the MCP server, so both follow the same rules and the same role.
 */
final class PageInput
{
    public const FIELDS = [
        'title', 'slug', 'blocks', 'status', 'published_at', 'is_home',
        'meta_title', 'meta_description', 'canonical_url', 'noindex', 'og_image',
    ];

    /**
     * @param  array<string, mixed>  $input  Blocks as JSON text or as a list.
     * @return array<string, mixed> The page's fields, ready to save.
     *
     * @throws ValidationException
     */
    public static function validate(array $input, User $user, ?Page $page = null): array
    {
        // A page keeps its language; a new one gets the one asked for, or the main language.
        $locale = $page?->locale ?? Languages::codeOrDefault(is_string($input['locale'] ?? null) ? $input['locale'] : null);

        if (! $user->canWriteLanguage($locale)) {
            throw ValidationException::withMessages(['locale' => __('admin.languages.errors.not_yours', ['name' => Languages::find($locale)?->name ?? $locale])]);
        }

        $input['slug'] = filled($input['slug'] ?? null)
            ? strtolower(trim((string) $input['slug'], '/ '))
            : Page::uniqueSlug((string) ($input['title'] ?? ''), $page?->id, $locale);

        if (is_array($input['blocks'] ?? null)) {
            $input['blocks'] = json_encode($input['blocks']);
        }

        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'required', 'string', 'max:190', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                // ZeeMS's own addresses, other languages' prefixes and content types' archives.
                Rule::notIn(Page::reservedSlugs($locale)),
                Rule::unique('pages', 'slug')->where('locale', $locale)->ignore($page?->id),
            ],
            'blocks' => ['nullable', 'string'],
            'status' => ['required', Rule::in(self::allowedStatuses($user))],
            'published_at' => ['nullable', 'date'],
            'is_home' => ['nullable', 'boolean'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'url', 'max:255'],
            'noindex' => ['nullable', 'boolean'],
            'og_image' => ['nullable', 'url', 'max:255'],
        ])->validate();

        if ($page === null) {
            $data['locale'] = $locale;
        }

        if (array_key_exists('blocks', $data)) {
            $data['blocks'] = app(BlockRenderer::class)->sanitize($data['blocks']);
        }

        $data['is_home'] = filter_var($input['is_home'] ?? false, FILTER_VALIDATE_BOOL);
        $data['noindex'] = filter_var($input['noindex'] ?? false, FILTER_VALIDATE_BOOL);

        // Without the right to publish, what decides when and where a page
        // goes live stays as it was: the editor sets it when publishing.
        if ($user->cannot(Permission::PAGES_PUBLISH)) {
            $data['is_home'] = (bool) $page?->is_home;
            $data['published_at'] = $page?->published_at;

            if ($page && $page->slug !== $data['slug'] && $page->is_home) {
                $data['slug'] = $page->slug;
            }
        }

        return $data;
    }

    /** @return list<string> */
    public static function allowedStatuses(User $user): array
    {
        return $user->can(Permission::PAGES_PUBLISH)
            ? [Page::STATUS_DRAFT, Page::STATUS_REVIEW, Page::STATUS_PUBLISHED]
            : [Page::STATUS_DRAFT, Page::STATUS_REVIEW];
    }
}
