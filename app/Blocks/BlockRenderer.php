<?php

namespace App\Blocks;

use App\Media\ResponsiveImages;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns a page's blocks into HTML, plain text and structured data, and
 * checks blocks coming from the editor.
 *
 * A page's blocks are a list of ["id" => "k3x9", "type" => "heading", "data" => [...]].
 */
class BlockRenderer
{
    public function __construct(
        private readonly BlockRegistry $registry,
        private readonly ResponsiveImages $images,
    ) {}

    /** @param  list<array<string, mixed>>|null  $blocks */
    public function render(?array $blocks): string
    {
        $context = new RenderContext;
        $html = [];

        foreach ($blocks ?? [] as $item) {
            $block = $this->registry->get((string) ($item['type'] ?? ''));
            $data = array_merge($block?->defaults() ?? [], (array) ($item['data'] ?? []));

            if (! $block || $block->isEmpty($data)) {
                continue;
            }

            $view = View::exists('theme::blocks.'.$block->type()) ? 'theme::blocks.'.$block->type() : $block->view();

            $html[] = trim(View::make($view, array_merge($data, $block->viewData($data, $context), ['block' => $item]))->render());
        }

        if ($context->has('embed')) {
            $html[] = trim(View::make('blocks.embed-script')->render());
        }

        if ($context->has('form')) {
            $html[] = trim(View::make('blocks.form-script')->render());
        }

        return $this->images->enhance(implode("\n", $html));
    }

    /** @param  list<array<string, mixed>>|null  $blocks */
    public function text(?array $blocks): string
    {
        $text = [];

        foreach ($blocks ?? [] as $item) {
            if ($block = $this->registry->get((string) ($item['type'] ?? ''))) {
                $text[] = $block->text(array_merge($block->defaults(), (array) ($item['data'] ?? [])));
            }
        }

        return trim(preg_replace('/\s+/u', ' ', implode(' ', $text)));
    }

    /**
     * Structured data from the blocks. FAQ blocks are merged into one
     * FAQPage, as a page should only have one.
     *
     * @param  list<array<string, mixed>>|null  $blocks
     * @return list<array<string, mixed>>
     */
    public function jsonLd(?array $blocks): array
    {
        $result = [];

        foreach ($blocks ?? [] as $item) {
            $block = $this->registry->get((string) ($item['type'] ?? ''));
            $data = $block?->jsonLd(array_merge($block->defaults(), (array) ($item['data'] ?? [])));

            if (! $data) {
                continue;
            }

            $type = $data['@type'] ?? null;

            if ($type === 'FAQPage' && isset($result['FAQPage'])) {
                $result['FAQPage']['mainEntity'] = array_merge($result['FAQPage']['mainEntity'], $data['mainEntity']);
            } else {
                $result[$type === 'FAQPage' ? 'FAQPage' : count($result)] = $data;
            }
        }

        return array_values($result);
    }

    /**
     * Blocks from the editor, checked and cleaned. Blocks of unknown types
     * (from a plugin that is turned off, say) are kept as they are.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public function sanitize(mixed $input, bool $lenient = false): array
    {
        if ($input === null || $input === '') {
            return [];
        }

        if (is_string($input)) {
            $input = json_decode($input, true);
        }

        if (! is_array($input)) {
            if ($lenient) {
                return [];
            }

            throw ValidationException::withMessages(['blocks' => __('admin.blocks.unreadable')]);
        }

        $clean = [];
        $errors = [];

        foreach (array_values($input) as $i => $item) {
            if (! is_array($item) || ! is_string($item['type'] ?? null)) {
                continue;
            }

            $id = is_string($item['id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{1,32}$/', $item['id'])
                ? $item['id'] : Str::lower(Str::random(8));
            $block = $this->registry->get($item['type']);

            if (! $block) {
                $clean[] = ['id' => $id, 'type' => $item['type'], 'data' => (array) ($item['data'] ?? [])];

                continue;
            }

            try {
                $clean[] = ['id' => $id, 'type' => $block->type(), 'data' => $block->sanitize((array) ($item['data'] ?? []))];
            } catch (InvalidBlock $e) {
                $errors[] = __('admin.blocks.error', ['number' => $i + 1, 'type' => $block->label(), 'message' => $e->getMessage()]);
            }
        }

        if ($errors && ! $lenient) {
            throw ValidationException::withMessages(['blocks' => $errors]);
        }

        return $clean;
    }

    /**
     * A single text block, for pages written in Markdown.
     *
     * @return list<array<string, mixed>>
     */
    public static function fromMarkdown(?string $markdown): array
    {
        return trim((string) $markdown) === ''
            ? []
            : [['id' => Str::lower(Str::random(8)), 'type' => 'text', 'data' => ['markdown' => (string) $markdown]]];
    }
}
