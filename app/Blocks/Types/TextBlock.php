<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Blocks\RenderContext;
use Illuminate\Support\Str;

/**
 * Paragraphs, lists, links and emphasis, written in Markdown. Raw HTML is
 * allowed, as only signed-in staff write content; unsafe links are not.
 */
class TextBlock extends Block
{
    public function type(): string
    {
        return 'text';
    }

    public function label(): string
    {
        return __('admin.blocks.text.label');
    }

    public function icon(): string
    {
        return '¶';
    }

    public function fields(): array
    {
        return [
            ['name' => 'markdown', 'kind' => 'markdown', 'label' => __('admin.blocks.text.label'),
                'placeholder' => __('admin.blocks.text.placeholder')],
        ];
    }

    public function isEmpty(array $data): bool
    {
        return trim($data['markdown']) === '';
    }

    public function viewData(array $data, RenderContext $context): array
    {
        return ['html' => self::markdown($data['markdown'])];
    }

    public function text(array $data): string
    {
        return strip_tags(self::markdown($data['markdown']));
    }

    public static function markdown(string $markdown): string
    {
        return Str::markdown($markdown, ['html_input' => 'allow', 'allow_unsafe_links' => false]);
    }
}
