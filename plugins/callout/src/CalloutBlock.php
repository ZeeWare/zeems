<?php

namespace ZeemsPlugins\Callout;

use App\Blocks\Block;
use App\Blocks\RenderContext;
use App\Blocks\Types\TextBlock;

class CalloutBlock extends Block
{
    public function type(): string
    {
        return 'callout';
    }

    public function label(): string
    {
        return __('callout::block.label');
    }

    public function icon(): string
    {
        return 'ℹ';
    }

    public function fields(): array
    {
        return [
            ['name' => 'tone', 'kind' => 'select', 'inline' => true, 'label' => __('callout::block.tone'), 'options' => [
                'info' => __('callout::block.info'),
                'tip' => __('callout::block.tip'),
                'warning' => __('callout::block.warning'),
            ]],
            ['name' => 'title', 'kind' => 'text', 'max' => 255, 'label' => __('callout::block.title'), 'placeholder' => __('callout::block.title_placeholder')],
            ['name' => 'markdown', 'kind' => 'markdown', 'max' => 10000, 'label' => __('callout::block.text')],
        ];
    }

    public function view(): string
    {
        return 'callout::callout';
    }

    public function viewData(array $data, RenderContext $context): array
    {
        return ['html' => TextBlock::markdown($data['markdown'])];
    }

    public function isEmpty(array $data): bool
    {
        return trim($data['markdown']) === '' && trim($data['title']) === '';
    }

    public function text(array $data): string
    {
        return trim($data['title'].' '.strip_tags(TextBlock::markdown($data['markdown'])));
    }
}
