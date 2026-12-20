<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class QuoteBlock extends Block
{
    public function type(): string
    {
        return 'quote';
    }

    public function label(): string
    {
        return __('admin.blocks.quote.label');
    }

    public function icon(): string
    {
        return '❝';
    }

    public function fields(): array
    {
        return [
            ['name' => 'text', 'kind' => 'textarea', 'style' => 'quote', 'max' => 5000,
                'label' => __('admin.blocks.quote.text'), 'placeholder' => __('admin.blocks.quote.placeholder')],
            ['name' => 'cite', 'kind' => 'text', 'label' => __('admin.blocks.quote.cite'), 'max' => 255],
        ];
    }

    public function isEmpty(array $data): bool
    {
        return trim($data['text']) === '';
    }

    public function text(array $data): string
    {
        return $data['text'];
    }
}
