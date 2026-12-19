<?php

namespace App\Mcp;

use App\Models\User;
use Closure;

/**
 * A ready-made task an AI client can offer its user, such as "write a page
 * about …". The builder returns the text of the first message.
 */
final class Prompt
{
    private string $title = '';

    private string $description = '';

    /** @var list<array{name: string, description: string, required: bool}> */
    private array $arguments = [];

    /** @var list<string> */
    private array $permissions = [];

    private ?Closure $builder = null;

    private function __construct(public readonly string $name) {}

    public static function make(string $name): self
    {
        return new self($name);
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

    public function argument(string $name, string $description, bool $required = false): self
    {
        $this->arguments[] = compact('name', 'description', 'required');

        return $this;
    }

    public function permission(string ...$permissions): self
    {
        $this->permissions = array_values($permissions);

        return $this;
    }

    /** @param  Closure(array<string, string>, Context): string  $builder */
    public function build(Closure $builder): self
    {
        $this->builder = $builder;

        return $this;
    }

    public function allows(User $user): bool
    {
        return $this->permissions === [] || array_filter($this->permissions, fn ($p) => $user->can($p)) !== [];
    }

    public function definition(): array
    {
        return array_filter([
            'name' => $this->name,
            'title' => $this->title ?: null,
            'description' => $this->description,
            'arguments' => $this->arguments ?: null,
        ], fn ($value) => $value !== null);
    }

    /** @param  array<string, string>  $arguments */
    public function messages(array $arguments, Context $context): array
    {
        foreach ($this->arguments as $argument) {
            if ($argument['required'] && blank($arguments[$argument['name']] ?? null)) {
                throw new McpException("The argument \"{$argument['name']}\" is required.", McpException::INVALID_PARAMS);
            }
        }

        $text = ($this->builder ?? fn () => '')($arguments, $context);

        return [
            'description' => $this->description,
            'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $text]]],
        ];
    }
}
