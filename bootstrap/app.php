<?php

use App\Http\Middleware\RedirectToInstaller;
use App\Installer\EnvironmentFile;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;

// A fresh download has no .env: create one with an APP_KEY so the installer
// has sessions and CSRF protection from its very first request.
EnvironmentFile::ensure(dirname(__DIR__).'/.env', dirname(__DIR__).'/.env.example');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [RedirectToInstaller::class]);
        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // More than post_max_size in one request: say so in words. Browsers get
        // resources/views/errors/413.blade.php instead of the generic error page.
        $exceptions->render(fn (PostTooLargeException $e, Request $request) => $request->is('api/*') || $request->expectsJson()
            ? response()->json(['message' => __('errors.413.title').'. '.__('errors.413.text')], 413)
            : null);
    })->create();
