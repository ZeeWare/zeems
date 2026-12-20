<?php

namespace App\Blocks;

/**
 * The block types the editor offers. Core types are registered in
 * AppServiceProvider; plugins will add theirs with register().
 */
class BlockRegistry
{
    /** @var array<string, Block> */
    private array $types = [];

    public function register(Block $block): void
    {
        $this->types[$block->type()] = $block;
    }

    public function get(string $type): ?Block
    {
        return $this->types[$type] ?? null;
    }

    /** @return array<string, Block> */
    public function all(): array
    {
        return $this->types;
    }

    /**
     * What the editor needs to know about each type, as JSON.
     *
     * @return list<array<string, mixed>>
     */
    public function editorSchema(): array
    {
        return array_values(array_map(fn (Block $block) => [
            'type' => $block->type(),
            'label' => $block->label(),
            'icon' => $block->icon(),
            'fields' => $block->fields(),
            'defaults' => $block->defaults(),
        ], $this->types));
    }
}
