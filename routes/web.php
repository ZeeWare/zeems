<?php

use App\Auth\Permission;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Api;
use App\Http\Controllers\Front;
use App\Http\Controllers\Install\InstallController;
use App\Http\Controllers\McpController;
use App\Http\Middleware\ApiAccess;
use App\Http\Middleware\EnsureNotInstalled;
use App\Http\Middleware\MarkStaticPreview;
use App\Http\Middleware\SetAdminLocale;
use App\Http\Middleware\SetInstallerLocale;
use App\Http\Middleware\SetSiteLocale;
use App\Http\Middleware\ThemePreviewBar;
use Illuminate\Support\Facades\Route;

// Installation wizard. Locked by EnsureNotInstalled once ZeeMS is installed.
Route::prefix('install')
    ->name('install.')
    ->middleware([EnsureNotInstalled::class, SetInstallerLocale::class])
    ->controller(InstallController::class)
    ->group(function () {
        Route::get('/', 'welcome')->name('welcome');
        Route::post('/', 'storeWelcome');
        Route::get('requirements', 'requirements')->name('requirements');
        Route::post('requirements', 'storeRequirements');
        Route::get('database', 'database')->name('database');
        Route::post('database', 'storeDatabase');
        Route::get('site', 'site')->name('site');
        Route::post('site', 'storeSite');
        Route::get('admin', 'admin')->name('admin');
        Route::post('admin', 'storeAdmin');
        Route::get('review', 'review')->name('review');
        Route::post('review', 'install');
    });

// Admin.
Route::prefix('admin')->name('admin.')->middleware(SetAdminLocale::class)->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [Admin\AuthController::class, 'create'])->name('login');
        Route::post('login', [Admin\AuthController::class, 'store'])->middleware('throttle:10,1');
    });

    Route::middleware(['auth', 'auth.session'])->group(function () {
        Route::get('/', Admin\DashboardController::class)->name('dashboard');
        Route::post('logout', [Admin\AuthController::class, 'destroy'])->name('logout');
        Route::get('account', [Admin\AccountController::class, 'edit'])->name('account.edit');
        Route::put('account', [Admin\AccountController::class, 'update'])->name('account.update');
        Route::post('account/tokens', [Admin\AccessTokenController::class, 'store'])->name('tokens.store');
        Route::delete('tokens/{token}', [Admin\AccessTokenController::class, 'destroy'])->name('tokens.destroy');
        Route::get('ai', [Admin\AiController::class, 'index'])->name('ai.index')->middleware('can:'.Permission::USERS_MANAGE);

        Route::middleware('can:'.Permission::PAGES_CREATE)->group(function () {
            Route::match(['post', 'put'], 'pages/preview', [Admin\PageController::class, 'preview'])->name('pages.preview');
            Route::resource('pages', Admin\PageController::class)->except('show');
            Route::post('pages/{page}/translate', [Admin\PageController::class, 'translate'])->name('pages.translate');
            Route::post('pages/{page}/up-to-date', [Admin\PageController::class, 'upToDate'])->name('pages.up-to-date');
            Route::prefix('content/{contentType:handle}')->name('entries.')->scopeBindings()->group(function () {
                Route::get('/', [Admin\EntryController::class, 'index'])->name('index');
                Route::get('create', [Admin\EntryController::class, 'create'])->name('create');
                Route::post('/', [Admin\EntryController::class, 'store'])->name('store');
                Route::match(['post', 'put'], 'preview', [Admin\EntryController::class, 'preview'])->name('preview');
                Route::get('{entry}/edit', [Admin\EntryController::class, 'edit'])->name('edit');
                Route::put('{entry}', [Admin\EntryController::class, 'update'])->name('update');
                Route::post('{entry}/translate', [Admin\EntryController::class, 'translate'])->name('translate');
                Route::post('{entry}/up-to-date', [Admin\EntryController::class, 'upToDate'])->name('up-to-date');
                Route::delete('{entry}', [Admin\EntryController::class, 'destroy'])->name('destroy');
            });
            Route::get('translations', [Admin\TranslationController::class, 'index'])->name('translations.index');
            Route::get('translations/export', [Admin\TranslationController::class, 'export'])->name('translations.export');
            Route::post('translations/import', [Admin\TranslationController::class, 'import'])->name('translations.import');
            Route::post('proposals/{proposal}/apply', [Admin\ProposalController::class, 'apply'])->name('proposals.apply');
            Route::post('proposals/{proposal}/discard', [Admin\ProposalController::class, 'discard'])->name('proposals.discard');
        });

        Route::resource('media', Admin\MediaController::class)->except(['create', 'show'])
            ->middleware('can:'.Permission::MEDIA_UPLOAD);

        Route::resource('redirects', Admin\RedirectController::class)->only(['index', 'store', 'destroy'])
            ->middleware('can:'.Permission::REDIRECTS_MANAGE);

        Route::middleware('can:'.Permission::ANALYTICS_VIEW)->group(function () {
            Route::get('analytics', [Admin\AnalyticsController::class, 'index'])->name('analytics');
            Route::post('analytics/refresh', [Admin\AnalyticsController::class, 'refresh'])->name('analytics.refresh');
            Route::get('analytics/realtime', [Admin\AnalyticsController::class, 'realtime'])->name('analytics.realtime');
            Route::get('analytics/search/page', [Admin\AnalyticsController::class, 'searchPage'])->name('analytics.search.page');
        });

        Route::middleware('can:'.Permission::SITE_PUBLISH)->group(function () {
            Route::get('publish', [Admin\PublishController::class, 'show'])->name('publish.show');
            Route::post('publish', [Admin\PublishController::class, 'build'])->name('publish.build');
            Route::get('publish/download', [Admin\PublishController::class, 'download'])->name('publish.download');
            Route::post('publish/check', [Admin\PublishController::class, 'check'])->name('publish.check');
            Route::post('publish/deploy', [Admin\PublishController::class, 'deploy'])->name('publish.deploy');
            Route::put('publish/target', [Admin\PublishController::class, 'target'])->name('publish.target')
                ->middleware('can:'.Permission::DEPLOY_CONFIGURE);
        });

        Route::middleware('can:'.Permission::SETTINGS_MANAGE)->group(function () {
            Route::get('settings', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
            Route::get('languages', [Admin\LanguageController::class, 'index'])->name('languages.index');
            Route::post('languages', [Admin\LanguageController::class, 'store'])->name('languages.store');
            Route::put('languages', [Admin\LanguageController::class, 'update'])->name('languages.update');
            Route::post('languages/{code}/move', [Admin\LanguageController::class, 'move'])->name('languages.move');
            Route::delete('languages/{code}', [Admin\LanguageController::class, 'destroy'])->name('languages.destroy');
        });

        Route::middleware('can:'.Permission::FORMS_MANAGE)->group(function () {
            Route::resource('forms', Admin\FormController::class)->except('show');
            Route::prefix('forms/{form}/submissions')->name('forms.submissions.')->scopeBindings()->controller(Admin\FormSubmissionController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('export', 'export')->name('export');
                Route::get('{submission}', 'show')->name('show');
                Route::delete('{submission}', 'destroy')->name('destroy');
            });
        });

        Route::middleware('can:'.Permission::SETTINGS_MANAGE)->prefix('api')->name('api.')->controller(Admin\ApiController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->name('update');
            Route::post('keys', 'storeKey')->name('keys.store');
            Route::delete('keys/{key}', 'destroyKey')->name('keys.destroy');
            Route::post('secret', 'secret')->name('secret');
        });

        Route::resource('users', Admin\UserController::class)->except('show')
            ->middleware('can:'.Permission::USERS_MANAGE);

        Route::middleware('can:'.Permission::PLUGINS_MANAGE)->prefix('plugins')->name('plugins.')->group(function () {
            Route::get('/', [Admin\PluginController::class, 'index'])->name('index');
            Route::post('/', [Admin\PluginController::class, 'upload'])->name('upload');
            Route::post('{plugin}/enable', [Admin\PluginController::class, 'enable'])->name('enable');
            Route::post('{plugin}/disable', [Admin\PluginController::class, 'disable'])->name('disable');
            Route::get('{plugin}/settings', [Admin\PluginController::class, 'settings'])->name('settings');
            Route::put('{plugin}/settings', [Admin\PluginController::class, 'saveSettings'])->name('settings.update');
            Route::delete('{plugin}', [Admin\PluginController::class, 'destroy'])->name('destroy');
        });

        Route::resource('content-types', Admin\ContentTypeController::class)->except('show')
            ->middleware('can:'.Permission::CONTENT_TYPES_MANAGE);
        Route::get('content-types/export', [Admin\ContentTransferController::class, 'export'])->name('content-types.export')
            ->middleware('can:'.Permission::CONTENT_TYPES_MANAGE);
        Route::post('content-types/import', [Admin\ContentTransferController::class, 'import'])->name('content-types.import')
            ->middleware('can:'.Permission::CONTENT_TYPES_MANAGE);
        Route::post('content-types/{content_type}/detach', [Admin\ContentTypeController::class, 'detach'])->name('content-types.detach')
            ->middleware('can:'.Permission::CONTENT_TYPES_MANAGE);

        Route::middleware('can:'.Permission::THEMES_MANAGE)->prefix('themes')->name('themes.')->group(function () {
            Route::get('/', [Admin\ThemeController::class, 'index'])->name('index');
            Route::post('/', [Admin\ThemeController::class, 'upload'])->name('upload');
            Route::post('preview/stop', [Admin\ThemeController::class, 'stopPreview'])->name('preview.stop');
            Route::post('{theme}/activate', [Admin\ThemeController::class, 'activate'])->name('activate');
            Route::post('{theme}/preview', [Admin\ThemeController::class, 'preview'])->name('preview');
            Route::get('{theme}/customize', [Admin\ThemeSettingsController::class, 'edit'])->name('customize');
            Route::put('{theme}/customize', [Admin\ThemeSettingsController::class, 'update'])->name('customize.update');
            Route::delete('{theme}/customize', [Admin\ThemeSettingsController::class, 'reset'])->name('customize.reset');
            Route::delete('{theme}', [Admin\ThemeController::class, 'destroy'])->name('destroy');
        });

        Route::middleware('can:'.Permission::ZEEMS_UPDATE)->prefix('updates')->name('updates.')->controller(Admin\UpdateController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'install')->name('install');
            Route::post('refresh', 'refresh')->name('refresh');
            Route::put('settings', 'settings')->name('settings');
        });

        // The store checks plugins.manage or themes.manage for each type.
        Route::prefix('store')->name('store.')->controller(Admin\StoreController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('refresh', 'refresh')->name('refresh');
            Route::post('requests/{storeRequest}/approve', 'approveRequest')->name('requests.approve');
            Route::post('requests/{storeRequest}/dismiss', 'dismissRequest')->name('requests.dismiss');
            Route::get('updates', 'updates')->name('updates');
            Route::post('updates', 'update')->name('update');
            Route::get('{type}/{slug}', 'show')->name('show');
            Route::post('{type}/{slug}', 'install')->name('install');
        });
    });
});

// The MCP server for AI assistants: token authentication, no session or CSRF.
Route::match(['get', 'post', 'delete'], 'mcp', McpController::class)
    ->withoutMiddleware('web')
    ->middleware('throttle:mcp')
    ->name('mcp');

// Forms, from the live site, static sites and headless front ends: no session or CSRF.
Route::match(['post', 'options'], 'zeems/forms/{handle}', Front\FormController::class)
    ->where('handle', '[a-z0-9-]+')
    ->withoutMiddleware('web')
    ->middleware('throttle:forms')
    ->name('forms.submit');

// The headless API (docs/API.md): read-only JSON, with a key or public.
Route::prefix('api/v1')->name('api.')->withoutMiddleware('web')->middleware(['throttle:api', ApiAccess::class])
    ->controller(Api\ContentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('site', 'site')->name('site');
        Route::get('navigation', 'navigation')->name('navigation');
        Route::get('pages', 'pages')->name('pages');
        Route::get('pages/{id}', 'page')->whereNumber('id')->name('page');
        Route::get('content-types', 'contentTypes')->name('content-types');
        Route::get('content-types/{handle}', 'contentType')->name('content-type');
        Route::get('content/{handle}', 'entries')->name('entries');
        Route::get('content/{handle}/{entry}', 'entry')->name('entry');
        Route::get('route', 'route')->name('route');
        Route::get('search', 'search')->name('search');
        Route::get('media', 'mediaIndex')->name('media');
        Route::get('media/{id}', 'media')->whereNumber('id')->name('media.show');
        Route::get('forms/{handle}', 'form')->name('form');
        Route::post('forms/{handle}', Front\FormController::class)->where('handle', '[a-z0-9-]+')->middleware('throttle:forms')->name('form.submit');
        Route::get('openapi.json', 'openapi')->name('openapi');
    });
Route::prefix('api/v1')->withoutMiddleware('web')->middleware(['throttle:api', ApiAccess::class])->group(function () {
    Route::options('{any?}', fn () => response('', 204))->where('any', '.*');
    Route::any('{any}', fn () => response()->json(['error' => ['code' => 'not_found', 'message' => __('api.errors.not_found')]], 404))->where('any', '.*');
});

// Public site. The catch-all page route must stay last.
Route::middleware([SetSiteLocale::class, MarkStaticPreview::class, ThemePreviewBar::class])->group(function () {
    Route::get('sitemap.xml', [Front\SeoFilesController::class, 'sitemap'])->name('sitemap');
    Route::get('robots.txt', [Front\SeoFilesController::class, 'robots'])->name('robots');
    Route::get('themes/{theme}/{path}', Front\ThemeAssetController::class)->where('path', '.*')->name('theme.asset');
    Route::get('plugins/{plugin}/{path}', Front\PluginAssetController::class)->where('path', '.*')->name('plugin.asset');
    Route::get('/', [Front\PageController::class, 'home'])->name('home');
    Route::get('{path}', [Front\PageController::class, 'show'])->where('path', '.*')->name('page');
});
