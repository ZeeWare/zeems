<?php

namespace App\Http\Middleware;

use App\Theme\ThemeManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While an administrator previews a theme, add a bar to the public pages
 * they see, to activate the theme or stop the preview.
 */
class ThemePreviewBar
{
    public function __construct(private readonly ThemeManager $themes) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $theme = $this->themes->previewing();
        $html = $response->getContent();

        if ($theme === null || ! is_string($html) || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html') || ! str_contains($html, '</body>')) {
            return $response;
        }

        $response->headers->set('Cache-Control', 'no-store, private');
        $bar = view('admin.themes.preview-bar', ['manifest' => $this->themes->find($theme)])->render();
        $position = strripos($html, '</body>');

        return $response->setContent(substr($html, 0, $position).$bar.substr($html, $position));
    }
}
