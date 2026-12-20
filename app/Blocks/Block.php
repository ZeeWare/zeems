<?php

namespace App\Blocks;

use Illuminate\Support\Str;

/**
 * A type of content block, like a heading, an image or a FAQ.
 *
 * A block type describes its fields once. The admin builds the editor from
 * them, sanitize() checks what comes back, and a Blade view renders it.
 * Themes can replace the view with templates/blocks/<type>.blade.php.
 *
 * Field kinds: text, url, textarea, markdown, code, select, checkbox, image,
 * and items (a repeatable group of the other kinds). A field with
 * "inline" => true is shown in the block's toolbar.
 */
abstract class Block
{
    /** Short machine name: "heading", "image". */
    abstract public function type(): string;

    abstract public function label(): string;

    /** One or two characters for the editor's block menu. */
    public function icon(): string
    {
        return '¶';
    }

    /** @return list<array<string, mixed>> */
    public function fields(): array
    {
        return [];
    }

    /** The view that renders the block, unless the theme has its own. */
    public function view(): string
    {
        return 'blocks.'.$this->type();
    }

    /**
     * Extra variables for the view, on top of the block's data.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function viewData(array $data, RenderContext $context): array
    {
        return [];
    }

    /** @param  array<string, mixed>  $data */
    public function isEmpty(array $data): bool
    {
        return false;
    }

    /**
     * Plain text, for excerpts and meta descriptions.
     *
     * @param  array<string, mixed>  $data
     */
    public function text(array $data): string
    {
        return '';
    }

    /**
     * Structured data (schema.org) the block adds to the page, if any.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    public function jsonLd(array $data): ?array
    {
        return null;
    }

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return $this->defaultsFor($this->fields());
    }

    /**
     * Normalises the data from the editor. Unknown keys are dropped.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws InvalidBlock
     */
    public function sanitize(array $data): array
    {
        return $this->sanitizeFields($this->fields(), $data);
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function defaultsFor(array $fields): array
    {
        $defaults = [];

        foreach ($fields as $field) {
            $defaults[$field['name']] = $field['default'] ?? match ($field['kind']) {
                'items' => [],
                'checkbox' => false,
                'select' => array_key_first($field['options']),
                default => '',
            };
        }

        return $defaults;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitizeFields(array $fields, array $data): array
    {
        $clean = [];

        foreach ($fields as $field) {
            $value = $data[$field['name']] ?? null;
            $label = $field['label'] ?? $field['name'];

            $clean[$field['name']] = match ($field['kind']) {
                'checkbox' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'select' => array_key_exists((string) $value, $field['options'])
                    ? (is_int(array_key_first($field['options'])) ? (int) $value : (string) $value)
                    : ($field['default'] ?? array_key_first($field['options'])),
                'url' => $this->url($value, $label),
                'image' => $this->url($value, $label, images: true),
                'text' => Str::limit(trim(preg_replace('/\s+/u', ' ', $this->string($value))), $field['max'] ?? 500, ''),
                'items' => $this->items($field, $value),
                default => Str::limit(str_replace("\r\n", "\n", $this->string($value)), $field['max'] ?? 100_000, ''),
            };
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<array<string, mixed>>
     */
    private function items(array $field, mixed $value): array
    {
        $items = [];

        foreach (is_array($value) ? array_slice(array_values($value), 0, $field['max'] ?? 100) : [] as $item) {
            $item = $this->sanitizeFields($field['fields'], is_array($item) ? $item : []);

            if (array_filter($item, fn ($v) => $v !== '' && $v !== false && $v !== [])) {
                $items[] = $item;
            }
        }

        return $items;
    }

    private function string(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value, "\n\r") : '';
    }

    /**
     * A link: a path on the site, an anchor, http(s), mailto: or tel:.
     * Images must be a path or http(s). Anything else, javascript: for
     * example, is refused.
     */
    protected function url(mixed $value, string $label, bool $images = false): string
    {
        $url = trim($this->string($value));

        if ($url === '') {
            return '';
        }

        $ok = $images
            ? preg_match('~^(/[^/]|https?://)~i', $url)
            : preg_match('~^(/|#|https?://|mailto:|tel:)~i', $url);

        if (! $ok || preg_match('/[\s<>"]/', $url) || strlen($url) > 2048) {
            throw new InvalidBlock(__('admin.blocks.bad_url', ['field' => $label]));
        }

        return $url;
    }
}
