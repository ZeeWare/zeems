<?php

namespace App\Http\Middleware;

use App\Api\Api;
use App\Auth\Permission;
use App\Installer\InstallState;
use App\Languages\Languages;
use App\Models\AccessToken;
use App\Models\ApiKey;
use App\Support\Origins;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * The door to the headless API:
 *
 * - it must be turned on (Settings → Headless API);
 * - a key, as "Authorization: Bearer zapi_…" or ?key=, unless published
 *   content is public; a personal access token (zeems_…) of someone who may
 *   edit every page also works, and may ask for drafts with ?preview=1;
 * - browsers on other sites: CORS, for any origin or the ones listed;
 * - answers carry an ETag, so unchanged content costs a 304 and no body.
 *
 * Links in answers point at the front end's address, when one is set.
 */
class ApiAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $cors = $this->cors($request);

        if (! Api::enabled() || ! InstallState::fromConfig()->isInstalled()) {
            return $this->error('not_enabled', __('api.errors.not_enabled'), 404, $cors);
        }

        if ($request->isMethod('OPTIONS')) {
            return response('', 204, $cors + [
                'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
                'Access-Control-Allow-Headers' => 'Authorization, Content-Type, Accept, If-None-Match',
                'Access-Control-Max-Age' => '86400',
            ]);
        }

        $credential = $request->bearerToken() ?? (is_string($request->query('key')) ? $request->query('key') : null);
        $preview = false;

        if ($credential !== null) {
            if ($key = ApiKey::findValid($credential)) {
                $key->touchUsed();
                $request->attributes->set('api.key', $key);
            } elseif ($token = AccessToken::findValid($credential)) {
                $token->touchUsed();
                $request->attributes->set('api.user', $token->user);
                $preview = $request->boolean('preview') && $token->user->can(Permission::PAGES_EDIT_ANY);
            } else {
                return $this->error('invalid_key', __('api.errors.invalid_key'), 401, $cors + ['WWW-Authenticate' => 'Bearer realm="ZeeMS API"']);
            }
        } elseif (! Api::isPublic()) {
            return $this->error('key_required', __('api.errors.key_required'), 401, $cors + ['WWW-Authenticate' => 'Bearer realm="ZeeMS API"']);
        }

        $request->attributes->set('api.preview', $preview);

        // ?lang=en: content in that language (published languages only, unless previewing).
        $language = Languages::default();
        if (is_string($code = $request->query('lang')) && $code !== '') {
            $found = Languages::find($code);

            if (! $found || (! $found->published && ! $preview)) {
                return $this->error('unknown_language', __('api.errors.unknown_language', ['lang' => $code]), 404, $cors);
            }

            $language = $found;
        }
        Languages::use($language);

        // Links point at the front end.
        $site = Api::siteUrl();
        if ($site) {
            URL::forceRootUrl($site);
            URL::forceScheme(parse_url($site, PHP_URL_SCHEME));
            app()->instance('zeems.static_main_url', $site);
        }

        try {
            $response = $next($request);
        } finally {
            if ($site) {
                URL::forceRootUrl(null);
                URL::forceScheme(null);
                app()->forgetInstance('zeems.static_main_url');
            }
        }

        $response->headers->add($cors);

        return $this->cache($request, $response, $preview || $credential !== null && ! Api::isPublic());
    }

    /** @return array<string, string> */
    private function cors(Request $request): array
    {
        $origin = $request->headers->get('Origin');

        if (! $origin) {
            return [];
        }

        $allowed = Api::origins();

        if ($allowed === []) {
            return ['Access-Control-Allow-Origin' => '*', 'Access-Control-Expose-Headers' => 'ETag, Link'];
        }

        $origin = Origins::normalize($origin);

        return $origin !== null && (in_array($origin, array_filter(array_map([Origins::class, 'normalize'], $allowed)), true) || Origins::allows($origin, $request->getHost()))
            ? ['Access-Control-Allow-Origin' => $origin, 'Vary' => 'Origin', 'Access-Control-Expose-Headers' => 'ETag, Link']
            : ['Vary' => 'Origin'];
    }

    /** An ETag on every answer, 304 when the client has it, and how long to keep it. */
    private function cache(Request $request, Response $response, bool $private): Response
    {
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return $response;
        }

        $etag = '"'.hash('xxh128', (string) $response->getContent()).'"';
        $response->headers->set('ETag', $etag);
        $response->headers->set('Cache-Control', $private ? 'private, no-cache' : 'public, max-age=60, stale-while-revalidate=300');

        $match = array_map('trim', explode(',', (string) $request->headers->get('If-None-Match')));

        if (in_array($etag, $match, true) || in_array('W/'.$etag, $match, true)) {
            $response->setNotModified();
        }

        return $response;
    }

    /** @param  array<string, string>  $headers */
    private function error(string $code, string $message, int $status, array $headers = []): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status, $headers);
    }
}
