<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Blocks\RenderContext;

/**
 * Questions and answers. Rendered as <details> so visitors can open them,
 * and described to search engines and AI assistants as a FAQPage.
 */
class FaqBlock extends Block
{
    /** HTML Google reads in FAQ answers. */
    private const ANSWER_TAGS = '<p><br><a><ul><ol><li><b><strong><i><em><h3><h4><h5><h6>';

    public function type(): string
    {
        return 'faq';
    }

    public function label(): string
    {
        return __('admin.blocks.faq.label');
    }

    public function icon(): string
    {
        return '?';
    }

    public function fields(): array
    {
        return [
            ['name' => 'items', 'kind' => 'items', 'label' => __('admin.blocks.faq.label'),
                'add' => __('admin.blocks.faq.add'), 'max' => 50, 'fields' => [
                    ['name' => 'question', 'kind' => 'text', 'style' => 'strong', 'max' => 500,
                        'label' => __('admin.blocks.faq.question'), 'placeholder' => __('admin.blocks.faq.question')],
                    ['name' => 'answer', 'kind' => 'markdown', 'rows' => 3, 'media' => false, 'max' => 20_000,
                        'label' => __('admin.blocks.faq.answer'), 'placeholder' => __('admin.blocks.faq.answer')],
                ]],
        ];
    }

    public function defaults(): array
    {
        return ['items' => [['question' => '', 'answer' => '']]];
    }

    public function isEmpty(array $data): bool
    {
        return $this->complete($data) === [];
    }

    public function viewData(array $data, RenderContext $context): array
    {
        return ['items' => array_map(fn ($item) => $item + ['html' => TextBlock::markdown($item['answer'])], $this->complete($data))];
    }

    public function text(array $data): string
    {
        return implode(' ', array_map(fn ($item) => $item['question'].' '.strip_tags(TextBlock::markdown($item['answer'])), $this->complete($data)));
    }

    public function jsonLd(array $data): ?array
    {
        $items = $this->complete($data);

        return $items ? [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn ($item) => [
                '@type' => 'Question',
                'name' => $item['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => trim(strip_tags(TextBlock::markdown($item['answer']), self::ANSWER_TAGS)),
                ],
            ], $items),
        ] : null;
    }

    /** Items with both a question and an answer. */
    private function complete(array $data): array
    {
        return array_values(array_filter(
            is_array($data['items'] ?? null) ? $data['items'] : [],
            fn ($item) => trim($item['question'] ?? '') !== '' && trim($item['answer'] ?? '') !== '',
        ));
    }
}
