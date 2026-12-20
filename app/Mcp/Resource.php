<?php

namespace App\Mcp;

use App\Models\User;
use Closure;

/**
 * Something an AI assistant can read for context before it changes anything:
 * the site, a page, the block types, the theme. Either one address
 * ("zeems://blocks") or a template ("zeems://pages/{id}") with a lister that
 * names the concrete resources.
 */
final class Resource
{
    private string $title = '';

    private string $description = '';

    private string $mimeType = 'application/json';

    /** @var list<string> */
    private array $permissions = [];

    private ?Closure $reader = null;

    private ?Closure $lister = null;

    private function __construct(public readonly string $uri, public readonly string $name, public readonly bool $template) {}

    public static function make(string $uri, string $name): self
    {
        return new self($uri, $name, false);
    }

    public static function template(string $uriTemplate, string $name): self
    {
        return new self($uriTemplate, $name, true);
    }

    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function description(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function mimeType(string $mimeType): self
    {
        $this->mimeType = $mimeType;

        return $this;
    }

    public function permission(string ...$permissions): self
    {
        $this->permissions = array_values($permissions);

        return $this;
    }

    /** @param  Closure(array<string, string>, Context): (string|array<mixed>)  $reader */
    public function read(Closure $reader): self
    {
        $this->reader = $reader;

        return $this;
    }

    /** @param  Closure(Context): list<array{uri: string, name: string, title?: string, description?: string}>  $lister */
    public function list(Closure $lister): self
    {
        $this->lister = $lister;

        return $this;
    }

    public function allows(User $user): bool
    {
        return $this->permissions === [] || array_filter($this->permissions, fn ($p) => $user->can($p)) !== [];
    }

    /** @return list<array<string, mixed>> The concrete resources, for resources/list. */
    public function listed(Context $context): array
    {
        if (! $this->template) {
            return [$this->describe(['uri' => $this->uri, 'name' => $this->name])];
        }

        return array_map(fn ($item) => $this->describe($item), $this->lister ? ($this->lister)($context) : []);
    }

    /** The template, for resources/templates/list. */
    public function templateDefinition(): array
    {
        return array_filter([
            'uriTemplate' => $this->uri,
            'name' => $this->name,
            'title' => $this->title ?: null,
            'description' => $this->description ?: null,
            'mimeType' => $this->mimeType,
        ]);
    }

    /** @return array<string, string>|null The template's values when the address matches. */
    public function match(string $uri): ?array
    {
        if (! $this->template) {
            return $uri === $this->uri ? [] : null;
        }

        $pattern = '~^'.preg_replace('~\\\\\{([a-z_]+)\\\\\}~', '(?<$1>[^/]+)', preg_quote($this->uri, '~')).'$~';

        if (! preg_match($pattern, $uri, $m)) {
            return null;
        }

        return array_map('rawurldecode', array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY));
    }

    /** @param  array<string, string>  $params */
    public function contents(string $uri, array $params, Context $context): array
    {
        $value = ($this->reader ?? fn () => '')($params, $context);
        $text = is_string($value) ? $value : json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return ['uri' => $uri, 'mimeType' => $this->mimeType, 'text' => $text];
    }

    private function describe(array $item): array
    {
        return array_filter($item + [
            'title' => $this->title ?: null,
            'description' => $this->description ?: null,
            'mimeType' => $this->mimeType,
        ], fn ($value) => $value !== null);
    }
}
