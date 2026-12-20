<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

/** Raw HTML, printed as it is. For forms and widgets from other services. */
class HtmlBlock extends Block
{
    public function type(): string
    {
        return 'html';
    }

    public function label(): string
    {
        return __('admin.blocks.html.label');
    }

    public function icon(): string
    {
        return '</>';
    }

    public function fields(): array
    {
        return [
            ['name' => 'html', 'kind' => 'code', 'label' => __('admin.blocks.html.label'), 'hint' => __('admin.blocks.html.hint')],
        ];
    }

    public function isEmpty(array $data): bool
    {
        return trim($data['html']) === '';
    }
}
