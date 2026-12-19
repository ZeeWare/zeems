<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Blocks\RenderContext;
use App\Models\ContentType;

/**
 * The latest (or next) entries of a content type, on any page: "the three
 * latest news items" on the home page, say. Uses the type's own order.
 */
class EntriesBlock extends Block
{
    public function type(): string
    {
        return 'entries';
    }

    public function label(): string
    {
        return __('admin.blocks.entries.label');
    }

    public function icon(): string
    {
        return '☰';
    }

    public function fields(): array
    {
        $types = [];
        foreach (ContentType::cached() as $type) {
            $types[$type->handle] = $type->name_plural;
        }

        return [
            ['name' => 'content_type', 'kind' => 'select', 'inline' => true, 'label' => __('admin.blocks.entries.type'),
                'options' => $types ?: ['' => __('admin.blocks.entries.no_types')]],
            ['name' => 'count', 'kind' => 'select', 'inline' => true, 'label' => __('admin.blocks.entries.count'),
                'options' => [3 => '3', 4 => '4', 6 => '6', 9 => '9', 12 => '12']],
            ['name' => 'heading', 'kind' => 'text', 'label' => __('admin.blocks.entries.heading'), 'max' => 200],
            ['name' => 'more', 'kind' => 'checkbox', 'label' => __('admin.blocks.entries.more')],
        ];
    }

    public function isEmpty(array $data): bool
    {
        return $this->contentType($data) === null;
    }

    public function viewData(array $data, RenderContext $context): array
    {
        $type = $this->contentType($data);
        $entries = $type?->listed()->with(['contentType', 'author'])->limit((int) $data['count'])->get() ?? collect();

        return ['type' => $type, 'entries' => $entries];
    }

    private function contentType(array $data): ?ContentType
    {
        foreach (ContentType::cached() as $type) {
            if ($type->handle === ($data['content_type'] ?? null)) {
                return $type;
            }
        }

        return null;
    }
}
