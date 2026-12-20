<?php

namespace App\Mcp\Tools;

use App\Analytics\Ga4Client;
use App\Auth\Permission;
use App\Mcp\Context;
use App\Mcp\Registry;
use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Seo\Analytics;
use App\Static\Deploy\Deployer;
use App\Static\Deploy\DeployException;
use App\Static\StaticSite;
use App\Static\StaticSiteBuilder;
use App\Theme\ThemeManager;
use Illuminate\Support\Facades\Validator;

/** The site as a whole: SEO health, settings, and building and sending the static site. */
final class SiteTools
{
    /** Settings an AI assistant may change, and how each is checked. Passwords and keys are not among them. */
    public const SETTINGS = [
        'site_name' => ['site.name', 'string', ['required', 'string', 'max:120']],
        'site_tagline' => ['site.tagline', ['string', 'null'], ['nullable', 'string', 'max:255']],
        'site_mode' => ['site.mode', 'string', ['required', 'in:dynamic,static']],
        'static_url' => ['static.url', ['string', 'null'], ['nullable', 'url', 'max:255']],
        'static_auto_build' => ['static.auto_build', 'boolean', ['boolean']],
        'ga4_measurement_id' => ['ga4.measurement_id', ['string', 'null'], ['nullable', 'regex:'.Analytics::MEASUREMENT_ID_PATTERN]],
        'ga4_consent_mode' => ['ga4.consent_mode', 'boolean', ['boolean']],
        'ga4_exclude_signed_in' => ['ga4.exclude_signed_in', 'boolean', ['boolean']],
        'ga4_consent_text' => ['ga4.consent_text', ['string', 'null'], ['nullable', 'string', 'max:500']],
        'seo_default_og_image' => ['seo.default_og_image', ['string', 'null'], ['nullable', 'url', 'max:255']],
        'seo_discourage_indexing' => ['seo.discourage_indexing', 'boolean', ['boolean']],
    ];

    public static function register(Registry $registry): void
    {
        $registry->add(Tool::make('seo_report')
            ->title('SEO health')
            ->description('What to improve for search engines: published pages without a meta description, hidden from search engines, images without alt text, and whether the whole site is hidden.')
            ->readOnly()
            ->handle(function (array $args, Context $context) {
                $published = Page::query()->published();
                $missing = (clone $published)->where(fn ($q) => $q->whereNull('meta_description')->orWhere('meta_description', ''));
                $details = $context->user->can(Permission::PAGES_CREATE);

                return array_filter([
                    'published_pages' => (clone $published)->count(),
                    'drafts' => Page::query()->where('status', Page::STATUS_DRAFT)->count(),
                    'waiting_for_review' => Page::query()->where('status', Page::STATUS_REVIEW)->count(),
                    'missing_meta_description' => (clone $missing)->count(),
                    'noindex_pages' => (clone $published)->where('noindex', true)->count(),
                    'images_missing_alt' => Media::query()->missingAlt()->count(),
                    'redirects' => Redirect::query()->count(),
                    'site_hidden_from_search_engines' => (bool) Setting::get('seo.discourage_indexing', false),
                    'pages_missing_meta_description' => $details ? $missing->limit(50)->get()->map(fn (Page $p) => ['id' => $p->id, 'title' => $p->title, 'path' => $p->path()])->all() : null,
                    'images_without_alt' => $context->user->can(Permission::MEDIA_UPLOAD)
                        ? Media::query()->missingAlt()->limit(50)->get()->map(fn (Media $m) => ['id' => $m->id, 'name' => $m->original_name, 'path' => $m->relativeUrl()])->all() : null,
                ], fn ($v) => $v !== null);
            }));

        $registry->add(Tool::make('get_settings')
            ->title('Get the settings')
            ->description('The site\'s settings: name, rendering mode, theme, Google Analytics and SEO.')
            ->permission(Permission::SETTINGS_MANAGE)
            ->readOnly()
            ->handle(fn () => self::settings()));

        $properties = [];
        foreach (self::SETTINGS as $name => [, $type]) {
            $properties[$name] = ['type' => $type];
        }
        $properties['site_mode']['enum'] = ['dynamic', 'static'];

        $registry->add(Tool::make('update_settings')
            ->title('Change the settings')
            ->description('Change some of the site\'s settings; the others stay as they are. site_mode "static" renders the site to HTML files.')
            ->input($properties)
            ->permission(Permission::SETTINGS_MANAGE)
            ->handle(function (array $args) {
                if ($args === []) {
                    throw new ToolError(__('admin.ai.errors.nothing_to_change'));
                }

                $rules = array_map(fn ($setting) => $setting[2], array_intersect_key(self::SETTINGS, $args));
                $data = Validator::make($args, $rules)->validate();

                Setting::put(collect($data)->mapWithKeys(fn ($value, $name) => [self::SETTINGS[$name][0] => $value])->all());
                StaticSite::contentChanged();

                return self::settings();
            }));

        $registry->add(Tool::make('site_status')
            ->title('Publishing status')
            ->description('Whether the site is dynamic or static, and for a static site: the last build, whether it is up to date, and where it is sent.')
            ->permission(Permission::SITE_PUBLISH)
            ->readOnly()
            ->handle(function () {
                $deployer = app(Deployer::class);

                return [
                    'mode' => Setting::get('site.mode', 'dynamic'),
                    'url' => StaticSite::enabled() ? StaticSite::baseUrl() : url('/'),
                    'last_build' => StaticSite::lastBuild(),
                    'needs_build' => StaticSite::enabled() && StaticSite::needsBuild(),
                    'deploy_target' => $deployer->type() ? $deployer->describe() : null,
                    'deploy_automatically' => $deployer->automatic(),
                    'last_deploy' => $deployer->last(),
                ];
            }));

        $registry->add(Tool::make('build_site')
            ->title('Build the static site')
            ->description('Render the site to HTML files now, and send it when sending is automatic. Only in static mode. Only what changed since the last build is rendered, unless full is true or the theme, settings or plugins changed.')
            ->input(['full' => ['type' => 'boolean', 'description' => 'Render every page, not only what changed.']])
            ->permission(Permission::SITE_PUBLISH)
            ->handle(function (array $args) {
                if (! StaticSite::enabled()) {
                    throw new ToolError(__('admin.ai.errors.not_static'));
                }

                $result = app(StaticSiteBuilder::class)->build(full: (bool) ($args['full'] ?? false));
                $deployer = app(Deployer::class);
                $answer = ['only_changes' => $result->incremental, 'pages' => $result->pages, 'files' => $result->files, 'removed' => $result->removed,
                    'seconds' => round($result->seconds, 2), 'url' => $result->baseUrl, 'warnings' => $result->warnings];

                if ($deployer->automatic()) {
                    try {
                        $answer['deployed'] = (array) $deployer->deploy();
                    } catch (DeployException $e) {
                        $answer['deploy_error'] = $e->getMessage();
                    }
                }

                return $answer;
            }));

        $registry->add(Tool::make('deploy_site')
            ->title('Send the static site')
            ->description('Send the built site to its target (FTP, SFTP, S3 or Netlify). Only files that changed are sent, unless "everything" is true.')
            ->input(['everything' => ['type' => 'boolean']])
            ->permission(Permission::SITE_PUBLISH)
            ->handle(function (array $args) {
                if (! StaticSite::enabled()) {
                    throw new ToolError(__('admin.ai.errors.not_static'));
                }

                try {
                    return ['target' => app(Deployer::class)->describe()] + (array) app(Deployer::class)->deploy((bool) ($args['everything'] ?? false));
                } catch (DeployException $e) {
                    throw new ToolError($e->getMessage());
                }
            }));
    }

    private static function settings(): array
    {
        $values = [];
        foreach (self::SETTINGS as $name => [$key]) {
            $values[$name] = Setting::get($key, match ($key) {
                'site.name' => config('app.name'),
                'site.mode' => 'dynamic',
                'static.auto_build', 'ga4.consent_mode', 'ga4.exclude_signed_in' => true,
                'seo.discourage_indexing' => false,
                default => null,
            });
        }

        return $values + [
            'site_url' => url('/'),
            'locale' => Setting::get('site.locale', config('app.locale')),
            'theme' => app(ThemeManager::class)->activeSetting(),
            'ga4_statistics_connected' => Ga4Client::fromSettings() !== null,
            'ai_changes_to_published_pages_need_review' => (bool) Setting::get('ai.review_published', true),
        ];
    }
}
