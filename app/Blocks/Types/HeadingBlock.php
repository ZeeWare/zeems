<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Blocks\RenderContext;

/** H2–H4. The page title is the only H1, so the outline stays clean. */
class HeadingBlock extends Block
{
    public function type(): string
    {
        return 'heading';
    }

    public function label(): string
    {
        return __('admin.blocks.heading.label');
    }

    public function icon(): string
    {
        return 'H';
    }

    public function fields(): array
    {
        return [
            ['name' => 'level', 'kind' => 'select', 'inline' => true, 'label' => __('admin.blocks.heading.level'),
                'options' => [2 => 'H2', 3 => 'H3', 4 => 'H4']],
            ['name' => 'text', 'kind' => 'text', 'style' => 'heading', 'max' => 255,
                'label' => __('admin.blocks.heading.text'), 'placeholder' => __('admin.blocks.heading.placeholder')],
        ];
    }

    public function isEmpty(array $data): bool
    {
        return $data['text'] === '';
    }

    public function viewData(array $data, RenderContext $context): array
    {
        return ['anchor' => $context->anchor($data['text'])];
    }

    public function text(array $data): string
    {
        return $data['text'];
    }
}
