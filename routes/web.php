<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Front;
use App\Http\Controllers\Install\InstallController;
use App\Http\Middleware\EnsureNotInstalled;
use App\Http\Middleware\MarkStaticPreview;
use App\Http\Middleware\SetInstallerLocale;
use App\Http\Middleware\SetSiteLocale;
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
Route::prefix('admin')->name('admin.')->middleware(SetSiteLocale::class)->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [Admin\AuthController::class, 'create'])->name('login');
        Route::post('login', [Admin\AuthController::class, 'store'])->middleware('throttle:10,1');
    });

    Route::middleware('auth')->group(function () {
        Route::get('/', Admin\DashboardController::class)->name('dashboard');
        Route::post('logout', [Admin\AuthController::class, 'destroy'])->name('logout');

        Route::match(['post', 'put'], 'pages/preview', [Admin\PageController::class, 'preview'])->name('pages.preview');
        Route::resource('pages', Admin\PageController::class)->except('show');
        Route::resource('media', Admin\MediaController::class)->except(['create', 'show']);
        Route::resource('redirects', Admin\RedirectController::class)->only(['index', 'store', 'destroy']);
        Route::get('settings', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
        Route::get('analytics', [Admin\AnalyticsController::class, 'index'])->name('analytics');
        Route::post('analytics/refresh', [Admin\AnalyticsController::class, 'refresh'])->name('analytics.refresh');
        Route::get('analytics/realtime', [Admin\AnalyticsController::class, 'realtime'])->name('analytics.realtime');
        Route::get('publish', [Admin\PublishController::class, 'show'])->name('publish.show');
        Route::post('publish', [Admin\PublishController::class, 'build'])->name('publish.build');
        Route::get('publish/download', [Admin\PublishController::class, 'download'])->name('publish.download');
        Route::put('publish/target', [Admin\PublishController::class, 'target'])->name('publish.target');
        Route::post('publish/check', [Admin\PublishController::class, 'check'])->name('publish.check');
        Route::post('publish/deploy', [Admin\PublishController::class, 'deploy'])->name('publish.deploy');
    });
});

// Public site. The catch-all page route must stay last.
Route::middleware([SetSiteLocale::class, MarkStaticPreview::class])->group(function () {
    Route::get('sitemap.xml', [Front\SeoFilesController::class, 'sitemap'])->name('sitemap');
    Route::get('robots.txt', [Front\SeoFilesController::class, 'robots'])->name('robots');
    Route::get('themes/{theme}/{path}', Front\ThemeAssetController::class)->where('path', '.*')->name('theme.asset');
    Route::get('/', [Front\PageController::class, 'home'])->name('home');
    Route::get('{path}', [Front\PageController::class, 'show'])->where('path', '.*')->name('page');
});
