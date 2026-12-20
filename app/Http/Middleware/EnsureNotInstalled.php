<?php

namespace App\Http\Middleware;

use App\Installer\InstallState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locks the installer once installation has finished.
 */
class EnsureNotInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (InstallState::fromConfig()->isInstalled()) {
            abort(404);
        }

        return $next($request);
    }
}
