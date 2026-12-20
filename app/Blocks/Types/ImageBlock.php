<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Blocks\RenderContext;

/**
 * An image from the media library, with an optional caption. Alt text comes
 * from the library unless the block sets its own.
 */
class ImageBlock extends Block
{
    public function type(): string
    {
        return 'image';
    }

    public function label(): string
    {
        return __('admin.blocks.image.label');
    }

    public function icon(): string
    {
        return '▣';
    }

    public function fields(): array
    {
        return [
            ['name' => 'size', 'kind' => 'select', 'inline' => true, 'label' => __('admin.blocks.image.size'),
                'options' => ['normal' => __('admin.blocks.image.normal'), 'wide' => __('admin.blocks.image.wide')]],
            ['name' => 'src', 'kind' => 'image', 'label' => __('admin.blocks.image.label')],
            ['name' => 'alt', 'kind' => 'text', 'label' => __('admin.blocks.image.alt'),
                'hint' => __('admin.blocks.image.alt_hint'), 'max' => 500],
            ['name' => 'caption', 'kind' => 'text', 'label' => __('admin.blocks.image.caption'), 'max' => 500],
        ];
    }

    public function isEmpty(array $data): bool
    {
        return $data['src'] === '';
    }

    public function viewData(array $data, RenderContext $context): array
    {
        return [
            'url' => str_starts_with($data['src'], '/') ? url($data['src']) : $data['src'],
            'sizes' => $data['size'] === 'wide' ? '(max-width: 1032px) 100vw, 1000px' : null,
        ];
    }

    public function text(array $data): string
    {
        return $data['caption'];
    }
}
