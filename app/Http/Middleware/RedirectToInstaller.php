<?php

namespace App\Http\Middleware;

use App\Installer\InstallState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends every request to the installation wizard until ZeeMS is installed.
 */
class RedirectToInstaller
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! InstallState::fromConfig()->isInstalled() && ! $request->is('install', 'install/*')) {
            return redirect()->route('install.welcome');
        }

        return $next($request);
    }
}
