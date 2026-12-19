<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Install\InstallController;
use App\Http\Middleware\EnsureNotInstalled;
use App\Http\Middleware\SetAdminLocale;
use App\Http\Middleware\SetInstallerLocale;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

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
        Route::get('login', [AuthController::class, 'create'])->name('login');
        Route::post('login', [AuthController::class, 'store'])->middleware('throttle:10,1');
    });

    Route::middleware('auth')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::post('logout', [AuthController::class, 'destroy'])->name('logout');
    });
});
