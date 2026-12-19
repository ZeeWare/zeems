<?php

namespace App\Mcp;

use App\Models\User;
use Closure;

/**
 * A tool an AI assistant can call. Described once, with a JSON Schema for
 * its arguments; the arguments are checked against it before the handler
 * runs. A tool with a permission is only listed for, and only runs for,
 * users who have it.
 *
 *   Tool::make('list_redirects')
 *       ->description('List the redirects.')
 *       ->input(['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200]])
 *       ->permission('redirects.manage')
 *       ->readOnly()
 *       ->handle(fn (array $args, Context $context) => [...]);
 */
final class Tool
{
    private string $title = '';

    private string $description = '';

    /** @var array<string, array<string, mixed>> */
    private array $properties = [];

    /** @var list<string> */
    private array $required = [];

    /** @var list<string> Any one of them is enough. */
    private array $permissions = [];

    private ?Closure $handler = null;

    private bool $readOnly = false;

    private bool $destructive = false;

    private function __construct(private string $name) {}

    public static function make(string $name): self
    {
        if (! preg_match('/^[a-z][a-z0-9_]{0,63}$/', $name)) {
            throw new \InvalidArgumentException("Invalid tool name: {$name}");
        }

        return new self($name);
    }

    public function name(): string
    {
        return $this->name;
    }

    /** The same tool under another name, for plugins: "<plugin>_<name>". */
    public function renamed(string $name): self
    {
        $copy = clone $this;
        $copy->name = self::make($name)->name;

        return $copy;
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

    /**
     * @param  array<string, array<string, mixed>>  $properties  JSON Schema for each argument.
     * @param  list<string>  $required
     */
    public function input(array $properties, array $required = []): self
    {
        $this->properties = $properties;
        $this->required = $required;

        return $this;
    }

    public function permission(string ...$permissions): self
    {
        $this->permissions = array_values($permissions);

        return $this;
    }

    public function readOnly(): self
    {
        $this->readOnly = true;

        return $this;
    }

    public function destructive(): self
    {
        $this->destructive = true;

        return $this;
    }

    /** @param  Closure(array<string, mixed>, Context): mixed  $handler */
    public function handle(Closure $handler): self
    {
        $this->handler = $handler;

        return $this;
    }

    public function allows(User $user): bool
    {
        if ($this->permissions === []) {
            return true;
        }

        foreach ($this->permissions as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return $this->permissions;
    }

    /** The tool as tools/list describes it. */
    public function definition(): array
    {
        return array_filter([
            'name' => $this->name,
            'title' => $this->title ?: null,
            'description' => $this->description,
            'inputSchema' => array_filter([
                'type' => 'object',
                'properties' => (object) $this->properties,
                'required' => $this->required ?: null,
                'additionalProperties' => false,
            ], fn ($value) => $value !== null),
            'annotations' => [
                'title' => $this->title ?: null,
                'readOnlyHint' => $this->readOnly,
                'destructiveHint' => ! $this->readOnly && $this->destructive,
                'openWorldHint' => false,
            ],
        ], fn ($value) => $value !== null);
    }

    public function isReadOnly(): bool
    {
        return $this->readOnly;
    }

    /**
     * Check the arguments against the schema and run the tool.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function call(array $arguments, Context $context): mixed
    {
        Schema::check($arguments, $this->properties, $this->required);

        return ($this->handler ?? fn () => throw new ToolError('This tool does nothing.'))($arguments, $context);
    }
}
