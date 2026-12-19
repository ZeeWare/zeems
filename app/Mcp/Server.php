<?php

namespace App\Mcp;

use App\Models\AiActivity;
use App\Models\Setting;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The MCP server: answers JSON-RPC messages from an AI client (over HTTP or
 * stdio) with ZeeMS's tools, resources and prompts. Every tool call runs as
 * the token's user, with that user's permissions, and is logged.
 *
 * See https://modelcontextprotocol.io/specification.
 */
class Server
{
    /** Newest first. */
    public const PROTOCOL_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public function __construct(private readonly Registry $registry) {}

    /**
     * Answer one message or a batch. Notifications get no answer (null).
     *
     * @param  mixed  $message  The decoded JSON.
     */
    public function handle(mixed $message, Context $context): ?array
    {
        if (is_array($message) && array_is_list($message) && $message !== []) {
            $answers = array_values(array_filter(array_map(fn ($m) => $this->handleOne($m, $context), $message)));

            return $answers ?: null;
        }

        return $this->handleOne($message, $context);
    }

    /** The answer to a message that is not valid JSON. */
    public static function parseError(): array
    {
        return self::error(null, McpException::PARSE_ERROR, 'Parse error: the message is not valid JSON.');
    }

    private function handleOne(mixed $message, Context $context): ?array
    {
        if (! is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($message['method'] ?? null)) {
            // A response from the client (to a request the server never sends) is ignored.
            return is_array($message) && (isset($message['result']) || isset($message['error'])) ? null
                : self::error($message['id'] ?? null, McpException::INVALID_REQUEST, 'Invalid request: expected a JSON-RPC 2.0 request.');
        }

        $isNotification = ! array_key_exists('id', $message);
        $id = $message['id'] ?? null;
        $params = $message['params'] ?? [];

        if (! is_array($params)) {
            return $isNotification ? null : self::error($id, McpException::INVALID_PARAMS, 'params must be an object.');
        }

        try {
            $result = $this->dispatch($message['method'], $params, $context);
        } catch (McpException $e) {
            return $isNotification ? null : self::error($id, $e->getCode(), $e->getMessage());
        } catch (Throwable $e) {
            Log::error('MCP request failed: '.$e->getMessage(), ['exception' => $e]);

            return $isNotification ? null : self::error($id, McpException::INTERNAL_ERROR, 'Internal error.');
        }

        return $isNotification ? null : ['jsonrpc' => '2.0', 'id' => $id, 'result' => (object) $result];
    }

    private function dispatch(string $method, array $params, Context $context): array
    {
        if (str_starts_with($method, 'notifications/')) {
            return [];
        }

        return match ($method) {
            'initialize' => $this->initialize($params),
            'ping', 'logging/setLevel' => [],
            'tools/list' => ['tools' => array_values(array_map(fn (Tool $t) => $t->definition(), $this->registry->tools($context->user)))],
            'tools/call' => $this->callTool($params, $context),
            'resources/list' => ['resources' => $this->listResources($context)],
            'resources/templates/list' => ['resourceTemplates' => array_values(array_map(
                fn (Resource $r) => $r->templateDefinition(),
                array_filter($this->registry->resources($context->user), fn (Resource $r) => $r->template),
            ))],
            'resources/read' => $this->readResource($params, $context),
            'prompts/list' => ['prompts' => array_values(array_map(fn (Prompt $p) => $p->definition(), $this->registry->prompts($context->user)))],
            'prompts/get' => $this->getPrompt($params, $context),
            default => throw new McpException("Method not found: {$method}", McpException::METHOD_NOT_FOUND),
        };
    }

    private function initialize(array $params): array
    {
        $requested = (string) ($params['protocolVersion'] ?? '');

        return [
            'protocolVersion' => in_array($requested, self::PROTOCOL_VERSIONS, true) ? $requested : self::PROTOCOL_VERSIONS[0],
            'capabilities' => [
                'tools' => ['listChanged' => false],
                'resources' => ['subscribe' => false, 'listChanged' => false],
                'prompts' => ['listChanged' => false],
                'logging' => (object) [],
            ],
            'serverInfo' => [
                'name' => 'zeems',
                'title' => 'ZeeMS – '.Setting::get('site.name', config('app.name')),
                'version' => (string) config('zeems.version'),
            ],
            'instructions' => implode("\n", [
                'You are working on the website "'.Setting::get('site.name', config('app.name')).'" ('.url('/').'), run with the ZeeMS CMS.',
                'You act as one of its users and have exactly that user\'s permissions; the tools listed are the ones they may use.',
                'Read zeems://site and zeems://blocks before writing pages. Pages are made of blocks; get_page shows them.',
                'Changes to published pages may be saved as proposals that a person reviews: say so when a tool reports it.',
                'Everything you do is logged with the token you use.',
            ]),
        ];
    }

    private function callTool(array $params, Context $context): array
    {
        $name = (string) ($params['name'] ?? '');
        $arguments = $params['arguments'] ?? [];
        $tool = $this->registry->tool($name);

        if ($tool === null) {
            throw new McpException("Unknown tool: {$name}", McpException::INVALID_PARAMS);
        }

        if (! is_array($arguments) || ($arguments !== [] && array_is_list($arguments))) {
            throw new McpException('arguments must be an object.', McpException::INVALID_PARAMS);
        }

        $context->reset();
        $result = null;

        try {
            if (! $tool->allows($context->user)) {
                throw ToolError::denied(__('admin.ai.errors.not_allowed', ['tool' => $name, 'role' => $context->user->roleEnum()->label()]));
            }

            $result = $this->runAs($context, fn () => $tool->call($arguments, $context));
            $answer = $this->toolResult($result, false);
        } catch (ToolError $e) {
            $context->outcome = $e->outcome;
            $context->message = $e->getMessage();
            $answer = $this->toolResult($e->getMessage(), true);
        } catch (ValidationException $e) {
            $context->outcome = AiActivity::ERROR;
            $context->message = implode(' ', array_merge(...array_values($e->errors())));
            $answer = $this->toolResult(['error' => 'Invalid input.', 'fields' => $e->errors()], true);
        } catch (AuthorizationException) {
            $context->outcome = AiActivity::DENIED;
            $context->message = __('admin.ai.errors.forbidden');
            $answer = $this->toolResult($context->message, true);
        } catch (ModelNotFoundException) {
            $context->outcome = AiActivity::ERROR;
            $context->message = __('admin.ai.errors.not_found');
            $answer = $this->toolResult($context->message, true);
        } catch (Throwable $e) {
            report($e);
            $context->outcome = AiActivity::ERROR;
            $context->message = $e->getMessage();
            $answer = $this->toolResult(__('admin.ai.errors.failed', ['error' => $e->getMessage()]), true);
        }

        $this->log($name, $arguments, $context);

        return $answer;
    }

    /** Run as the token's user, in the site's language, as the admin would. */
    private function runAs(Context $context, callable $callback): mixed
    {
        $previousUser = Auth::user();
        $previousLocale = app()->getLocale();

        Auth::setUser($context->user);
        app()->setLocale((string) Setting::get('site.locale', config('app.locale')));

        try {
            return $callback();
        } finally {
            $previousUser ? Auth::setUser($previousUser) : Auth::forgetUser();
            app()->setLocale($previousLocale);
        }
    }

    private function toolResult(mixed $value, bool $isError): array
    {
        $text = is_string($value) ? $value : json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $result = ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];

        // Clients that read structured results get the same data as an object.
        if (! $isError && is_array($value) && ! array_is_list($value)) {
            $result['structuredContent'] = $value;
        }

        return $result;
    }

    private function log(string $tool, array $arguments, Context $context): void
    {
        AiActivity::create([
            'user_id' => $context->user->id,
            'access_token_id' => $context->token?->id,
            'token_name' => $context->token?->name ?? ($context->transport === 'stdio' ? 'stdio' : null),
            'tool' => $tool,
            'arguments' => AiActivity::redact($arguments),
            'outcome' => $context->outcome,
            'message' => $context->message !== null ? mb_substr($context->message, 0, 1000) : null,
            'subject_type' => $context->subjectType,
            'subject_id' => $context->subjectId,
        ]);
    }

    private function listResources(Context $context): array
    {
        $listed = [];

        foreach ($this->registry->resources($context->user) as $resource) {
            array_push($listed, ...$this->runAs($context, fn () => $resource->listed($context)));
        }

        return $listed;
    }

    private function readResource(array $params, Context $context): array
    {
        $uri = (string) ($params['uri'] ?? '');

        foreach ($this->registry->resources($context->user) as $resource) {
            if (($values = $resource->match($uri)) !== null) {
                try {
                    return ['contents' => [$this->runAs($context, fn () => $resource->contents($uri, $values, $context))]];
                } catch (ModelNotFoundException|ToolError) {
                    break;
                }
            }
        }

        throw new McpException("Resource not found: {$uri}", McpException::RESOURCE_NOT_FOUND);
    }

    private function getPrompt(array $params, Context $context): array
    {
        $prompt = $this->registry->prompts($context->user)[(string) ($params['name'] ?? '')] ?? null;

        if ($prompt === null) {
            throw new McpException('Unknown prompt: '.($params['name'] ?? ''), McpException::INVALID_PARAMS);
        }

        $arguments = array_map('strval', array_filter((array) ($params['arguments'] ?? []), 'is_scalar'));

        return $this->runAs($context, fn () => $prompt->messages($arguments, $context));
    }

    private static function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => is_string($id) || is_int($id) ? $id : null, 'error' => ['code' => $code, 'message' => $message]];
    }
}
