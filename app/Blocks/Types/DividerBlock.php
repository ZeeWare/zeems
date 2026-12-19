<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class DividerBlock extends Block
{
    public function type(): string
    {
        return 'divider';
    }

    public function label(): string
    {
        return __('admin.blocks.divider.label');
    }

    public function icon(): string
    {
        return '—';
    }
}
