<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Blocks\InvalidBlock;
use App\Blocks\RenderContext;

/** A call to action. Clicks are sent to Google Analytics as "cta_click". */
class ButtonBlock extends Block
{
    public function type(): string
    {
        return 'button';
    }

    public function label(): string
    {
        return __('admin.blocks.button.label');
    }

    public function icon(): string
    {
        return '⬭';
    }

    public function fields(): array
    {
        return [
            ['name' => 'style', 'kind' => 'select', 'inline' => true, 'label' => __('admin.blocks.button.style'),
                'options' => ['primary' => __('admin.blocks.button.primary'), 'secondary' => __('admin.blocks.button.secondary')]],
            ['name' => 'text', 'kind' => 'text', 'style' => 'button', 'max' => 120,
                'label' => __('admin.blocks.button.text'), 'placeholder' => __('admin.blocks.button.placeholder')],
            ['name' => 'url', 'kind' => 'url', 'label' => __('admin.blocks.button.url'),
                'placeholder' => __('admin.blocks.button.url_placeholder'), 'hint' => __('admin.blocks.button.url_hint')],
            ['name' => 'new_tab', 'kind' => 'checkbox', 'label' => __('admin.blocks.button.new_tab')],
        ];
    }

    public function sanitize(array $data): array
    {
        $data = parent::sanitize($data);

        if (($data['text'] === '') !== ($data['url'] === '')) {
            throw new InvalidBlock(__('admin.blocks.button.incomplete'));
        }

        return $data;
    }

    public function isEmpty(array $data): bool
    {
        return $data['text'] === '' || $data['url'] === '';
    }

    public function viewData(array $data, RenderContext $context): array
    {
        return ['href' => str_starts_with($data['url'], '/') ? url($data['url']) : $data['url']];
    }
}
