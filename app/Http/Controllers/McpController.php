<?php

namespace App\Http\Controllers;

use App\Installer\InstallState;
use App\Mcp\Context;
use App\Mcp\Server;
use App\Models\AccessToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * The MCP server over Streamable HTTP: one endpoint, /mcp, that takes JSON-RPC
 * messages by POST and answers with JSON. Authenticated with a personal access
 * token as a bearer token. No server-sent events: the server never starts a
 * conversation, so GET is not offered.
 */
class McpController extends Controller
{
    public function __invoke(Request $request, Server $server): JsonResponse|Response
    {
        abort_unless(config('zeems.mcp.enabled'), 404);

        if (! InstallState::fromConfig()->isInstalled()) {
            return response()->json(['error' => 'ZeeMS is not installed yet.'], 503);
        }

        // Browsers send Origin: refuse other sites (DNS rebinding), as the specification asks.
        if (($origin = $request->headers->get('Origin')) && ! $this->sameOrigin($origin, $request)) {
            return response()->json(['error' => 'Origin not allowed.'], 403);
        }

        if (! $request->isMethod('POST')) {
            return response('', 405, ['Allow' => 'POST']);
        }

        $version = $request->headers->get('MCP-Protocol-Version');
        if ($version !== null && ! in_array($version, Server::PROTOCOL_VERSIONS, true)) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => "Unsupported protocol version: {$version}"]], 400);
        }

        $token = $this->token($request);
        if ($token === null) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => __('admin.ai.errors.unauthenticated')]], 401, [
                'WWW-Authenticate' => 'Bearer realm="ZeeMS", error="invalid_token"',
            ]);
        }

        $token->touchUsed();
        $message = json_decode($request->getContent(), true);
        $answer = json_last_error() !== JSON_ERROR_NONE
            ? Server::parseError()
            : $server->handle($message, new Context($token->user, $token, 'http'));

        $headers = [];
        if (is_array($message) && ($message['method'] ?? null) === 'initialize') {
            $headers['Mcp-Session-Id'] = (string) Str::uuid();
        }

        // Only notifications or responses: accepted, nothing to say.
        if ($answer === null) {
            return response('', 202, $headers);
        }

        return response()->json($answer, 200, $headers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function token(Request $request): ?AccessToken
    {
        $plain = $request->bearerToken();

        return $plain ? AccessToken::findValid($plain) : null;
    }

    private function sameOrigin(string $origin, Request $request): bool
    {
        $host = parse_url($origin, PHP_URL_HOST);

        return $host !== null && strcasecmp($host, $request->getHost()) === 0;
    }
}
