<?php

namespace App\Mcp\Library;

use App\Analytics\DateRange;
use App\Auth\Permission;
use App\Languages\Languages;
use App\Mcp\Context;
use App\Mcp\Registry;
use App\Mcp\Resource;
use App\Mcp\ToolError;
use App\Mcp\Tools\AnalyticsTools;
use App\Mcp\Tools\EntryTools;
use App\Mcp\Tools\LanguageTools;
use App\Mcp\Tools\PageTools;
use App\Models\ContentType;
use App\Models\Page;
use App\Models\Setting;
use App\Theme\ThemeManager;
use Illuminate\Support\Facades\File;

/** What an AI assistant can read before it changes anything. */
final class Resources
{
    public static function register(Registry $registry): void
    {
        $registry->addResource(Resource::make('zeems://site', 'site')
            ->title('The site')
            ->description('Name, address, language, rendering mode, theme, and what the signed-in user may do.')
            ->read(fn (array $params, Context $context) => [
                'name' => Setting::get('site.name', config('app.name')),
                'tagline' => Setting::get('site.tagline'),
                'url' => url('/'),
                'language' => Setting::get('site.locale', config('app.locale')),
                'languages' => array_keys(Languages::all()),
                'mode' => Setting::get('site.mode', 'dynamic'),
                'theme' => app(ThemeManager::class)->activeSetting(),
                'zeems_version' => config('zeems.version'),
                'pages' => ['published' => Page::query()->published()->count(), 'total' => Page::query()->count()],
                'ai_changes_to_published_pages_need_review' => (bool) Setting::get('ai.review_published', true),
                'you' => [
                    'name' => $context->user->name,
                    'role' => $context->user->role,
                    'role_description' => $context->user->roleEnum()->description(),
                    'permissions' => $context->user->roleEnum()->permissions(),
                ],
            ]));

        $registry->addResource(Resource::make('zeems://languages', 'languages')
            ->title('Languages')
            ->description('The languages the site is published in, and which is the main one.')
            ->read(fn () => LanguageTools::describe()));

        $registry->addResource(Resource::make('zeems://blocks', 'blocks')
            ->title('Block types')
            ->description('The kinds of blocks pages are made of, with their fields.')
            ->permission(Permission::PAGES_CREATE)
            ->read(fn () => PageTools::blockTypes()));

        $registry->addResource(Resource::make('zeems://content-types', 'content-types')
            ->title('Content types')
            ->description('The kinds of content besides pages, with their fields.')
            ->permission(Permission::PAGES_CREATE)
            ->read(fn () => ['content_types' => array_map(fn ($t) => EntryTools::describe($t), array_values(ContentType::cached()))]));

        $registry->addResource(Resource::template('zeems://pages/{id}', 'page')
            ->title('Page')
            ->description('A page with all its fields and blocks.')
            ->permission(Permission::PAGES_CREATE)
            ->list(fn () => Page::query()->orderByDesc('is_home')->orderByDesc('updated_at')->limit(100)->get(['id', 'title', 'slug', 'is_home'])
                ->map(fn (Page $p) => ['uri' => 'zeems://pages/'.$p->id, 'name' => 'page-'.$p->id, 'title' => $p->title])->all())
            ->read(fn (array $params) => PageTools::details(Page::query()->findOrFail((int) $params['id']))));

        $registry->addResource(Resource::make('zeems://theme', 'theme')
            ->title('Active theme')
            ->description('The theme visitors see, and its templates.')
            ->read(function () {
                $themes = app(ThemeManager::class);
                $manifest = $themes->find($themes->activeSetting());

                return [
                    'slug' => $themes->activeSetting(),
                    'name' => $manifest?->name(),
                    'version' => $manifest?->version(),
                    'description' => $manifest?->description(),
                    'templates' => self::templates(),
                    'note' => 'Read a template at zeems://theme/templates/{name}, e.g. zeems://theme/templates/page. Templates left out come from zee-starter.',
                ];
            }));

        $registry->addResource(Resource::template('zeems://theme/templates/{name}', 'theme-template')
            ->title('Theme template')
            ->description('A Blade template of the active theme, to see how pages are laid out.')
            ->mimeType('text/plain')
            ->permission(Permission::PAGES_CREATE, Permission::THEMES_MANAGE)
            ->list(fn () => array_map(fn ($name) => ['uri' => 'zeems://theme/templates/'.$name, 'name' => 'template-'.str_replace('.', '-', $name), 'title' => $name], self::templates()))
            ->read(function (array $params) {
                $name = $params['name'];

                if (! in_array($name, self::templates(), true)) {
                    throw new ToolError('Unknown template.');
                }

                $themes = app(ThemeManager::class);
                $file = str_replace('.', '/', $name).'.blade.php';
                $path = $themes->path($themes->activeSetting(), 'templates/'.$file);

                return (string) file_get_contents(is_file($path) ? $path : $themes->path(ThemeManager::DEFAULT, 'templates/'.$file));
            }));

        $registry->addResource(Resource::make('zeems://analytics/overview', 'analytics')
            ->title('Statistics, last 28 days')
            ->description('The Google Analytics 4 overview for the last 28 full days.')
            ->permission(Permission::ANALYTICS_VIEW)
            ->read(fn () => AnalyticsTools::call(fn ($reports) => $reports->overview(new DateRange(DateRange::DEFAULT)))));
    }

    /** @return list<string> Template names in the active and the default theme, as "page" or "partials.header". */
    private static function templates(): array
    {
        $themes = app(ThemeManager::class);
        $names = [];

        foreach (array_unique([$themes->activeSetting(), ThemeManager::DEFAULT]) as $theme) {
            $dir = $themes->path($theme, 'templates');

            foreach (is_dir($dir) ? File::allFiles($dir) : [] as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php')) {
                    $names[] = str_replace(['/', '\\'], '.', substr($file->getRelativePathname(), 0, -10));
                }
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }
}
