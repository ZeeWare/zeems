<?php

namespace App\Languages;

use App\Blocks\BlockRegistry;
use App\Blocks\BlockRenderer;
use App\Content\Field;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;
use App\Models\User;
use App\Plugins\Hooks;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Translations as XLIFF 1.2, the format translation agencies and their
 * tools read: one <file> per page or entry, one <trans-unit> per text (the
 * title, SEO fields, text fields and the texts in blocks). Units carry the
 * existing translation as <target> when there is one.
 *
 * Importing writes the targets into the translation, which is created as a
 * draft when missing. Its blocks and fields follow the source's structure.
 * When the source has not changed since the export, the translation is
 * marked as up to date.
 */
final class Xliff
{
    public const NS = 'urn:oasis:names:tc:xliff:document:1.2';

    /** Kinds of block fields that hold text to translate. */
    private const TEXT_KINDS = ['text', 'textarea', 'markdown'];

    /** Content type field types that hold text to translate. */
    private const TEXT_FIELDS = ['text', 'textarea', 'markdown'];

    /**
     * @param  iterable<Page|Entry>  $sources  In the source language.
     */
    public static function export(iterable $sources, string $target): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $root = $dom->createElementNS(self::NS, 'xliff');
        $root->setAttribute('version', '1.2');
        $dom->appendChild($root);

        foreach ($sources as $source) {
            $translation = $source->translation($target);
            $existing = $translation && $translation->getKey() !== $source->getKey() ? self::units($translation) : [];
            $kind = $source instanceof Page ? 'page' : 'entry';

            $file = $dom->createElementNS(self::NS, 'file');
            $file->setAttribute('original', $kind.':'.$source->getKey());
            $file->setAttribute('source-language', (string) $source->locale);
            $file->setAttribute('target-language', $target);
            $file->setAttribute('datatype', 'plaintext');

            $header = $dom->createElementNS(self::NS, 'header');
            $note = $dom->createElementNS(self::NS, 'note');
            $note->appendChild($dom->createTextNode($source instanceof Entry
                ? $source->contentType->name.': '.$source->title.' ('.$source->url().')'
                : $source->title.' ('.$source->url().')'));
            $header->appendChild($note);
            $file->appendChild($header);

            $body = $dom->createElementNS(self::NS, 'body');
            foreach (self::units($source) as $id => $text) {
                $unit = $dom->createElementNS(self::NS, 'trans-unit');
                $unit->setAttribute('id', $id);
                $unit->setAttribute('resname', $id);
                $sourceEl = $dom->createElementNS(self::NS, 'source');
                $sourceEl->appendChild($dom->createTextNode($text));
                $unit->appendChild($sourceEl);

                if (isset($existing[$id]) && $existing[$id] !== '') {
                    $targetEl = $dom->createElementNS(self::NS, 'target');
                    $targetEl->appendChild($dom->createTextNode($existing[$id]));
                    $unit->appendChild($targetEl);
                }

                $body->appendChild($unit);
            }

            $file->appendChild($body);
            $root->appendChild($file);
        }

        return $dom->saveXML();
    }

    /**
     * Write the translations in a file.
     *
     * @return array{created: int, updated: int, up_to_date: int, errors: list<string>}
     *
     * @throws InvalidArgumentException When the file is not XLIFF.
     */
    public static function import(string $xml, User $user): array
    {
        $report = ['created' => 0, 'updated' => 0, 'up_to_date' => 0, 'errors' => []];
        $dom = new DOMDocument;

        // No network and no entities: the file comes from outside.
        if (trim($xml) === '' || str_contains($xml, '<!ENTITY') || ! @$dom->loadXML($xml, LIBXML_NONET)) {
            throw new InvalidArgumentException(__('admin.languages.xliff.errors.not_xliff'));
        }

        if ($dom->documentElement?->localName !== 'xliff') {
            throw new InvalidArgumentException(__('admin.languages.xliff.errors.not_xliff'));
        }

        foreach ($dom->getElementsByTagNameNS('*', 'file') as $file) {
            /** @var DOMElement $file */
            $original = $file->getAttribute('original');
            $label = $original ?: '?';

            try {
                $result = self::importFile($file, $user);
                $report[$result['created'] ? 'created' : 'updated']++;
                $report['up_to_date'] += $result['up_to_date'] ? 1 : 0;

                if (! $result['up_to_date']) {
                    $report['errors'][] = __('admin.languages.xliff.errors.source_changed', ['file' => $label]);
                }
            } catch (InvalidArgumentException $e) {
                $report['errors'][] = $label.': '.$e->getMessage();
            }
        }

        return $report;
    }

    /** @return array{created: bool, up_to_date: bool} */
    private static function importFile(DOMElement $file, User $user): array
    {
        [$kind, $id] = array_pad(explode(':', $file->getAttribute('original'), 2), 2, '');
        $source = match ($kind) {
            'page' => Page::query()->find((int) $id),
            'entry' => Entry::query()->with('contentType')->find((int) $id),
            default => null,
        };
        $language = Languages::find(strtolower($file->getAttribute('target-language')));

        if ($source === null) {
            throw new InvalidArgumentException(__('admin.languages.xliff.errors.no_source'));
        }
        if ($language === null || $language->code === $source->locale) {
            throw new InvalidArgumentException(__('admin.languages.xliff.errors.language', ['language' => $file->getAttribute('target-language')]));
        }
        if (! $user->canWriteLanguage($language->code)) {
            throw new InvalidArgumentException(__('admin.languages.errors.not_yours', ['name' => $language->name]));
        }
        if ($source instanceof Entry && ! $source->contentType->isTranslatable()) {
            throw new InvalidArgumentException(__('admin.ai.errors.not_translatable', ['type' => $source->contentType->name_plural]));
        }

        $targets = [];
        $sources = [];
        foreach ($file->getElementsByTagNameNS('*', 'trans-unit') as $unit) {
            /** @var DOMElement $unit */
            $unitId = $unit->getAttribute('id');
            $sources[$unitId] = (string) ($unit->getElementsByTagNameNS('*', 'source')->item(0)?->textContent ?? '');
            $target = $unit->getElementsByTagNameNS('*', 'target')->item(0)?->textContent;

            if ($target !== null && trim($target) !== '') {
                $targets[$unitId] = $target;
            }
        }

        $translation = $source->translation($language->code);
        $created = $translation === null;

        if ($created) {
            $translation = $source->newTranslation($language->code);
            $translation->author_id = $user->id;
        } elseif (Gate::forUser($user)->denies('update', $translation)) {
            throw new InvalidArgumentException(__('admin.languages.xliff.errors.not_allowed', ['title' => $translation->title]));
        }

        self::apply($source, $translation, $targets);

        if ($created && isset($targets['title'])) {
            $translation->slug = $translation instanceof Page
                ? Page::uniqueSlug($targets['title'], null, $language->code)
                : Entry::uniqueSlug($source->contentType, $targets['title'], null, $language->code);
        }

        $translation->save();

        if ($created) {
            app(Hooks::class)->fire('translation.created', $translation, $source);
        }

        // Nothing changed in the source since the export: the translation is up to date.
        $upToDate = $sources == self::units($source);
        if ($upToDate && $translation->translated_from_id === $source->getKey()) {
            $translation->markUpToDate();
        }

        return ['created' => $created, 'up_to_date' => $upToDate];
    }

    /**
     * The texts to translate, by unit id: "title", "block.<id>.<field>",
     * "block.<id>.<field>.<n>.<subfield>", "field.<key>", "field.<key>.<n>.<subfield>".
     *
     * @return array<string, string>
     */
    public static function units(Page|Entry $model): array
    {
        $units = [];

        foreach (['title', 'meta_title', 'meta_description'] as $key) {
            if (filled($model->{$key})) {
                $units[$key] = (string) $model->{$key};
            }
        }

        if ($model instanceof Entry) {
            foreach (self::textFields($model->contentType) as $field) {
                $value = $model->field($field->key);

                if ($field->type === 'group') {
                    foreach ((array) $value as $n => $row) {
                        foreach ($field->subfields as $sub) {
                            if (in_array($sub->type, self::TEXT_FIELDS, true) && filled($row[$sub->key] ?? null)) {
                                $units["field.{$field->key}.{$n}.{$sub->key}"] = (string) $row[$sub->key];
                            }
                        }
                    }
                } elseif (is_string($value) && $value !== '') {
                    $units["field.{$field->key}"] = $value;
                }
            }
        }

        $schemas = self::blockSchemas();
        foreach ((array) ($model->blocks ?? []) as $i => $block) {
            $blockId = (string) ($block['id'] ?? 'at-'.$i);

            foreach ($schemas[$block['type'] ?? ''] ?? [] as $field) {
                $value = $block['data'][$field['name']] ?? null;

                if ($field['kind'] === 'items') {
                    foreach ((array) $value as $n => $item) {
                        foreach ($field['fields'] ?? [] as $sub) {
                            if (in_array($sub['kind'], self::TEXT_KINDS, true) && filled($item[$sub['name']] ?? null)) {
                                $units["block.{$blockId}.{$field['name']}.{$n}.{$sub['name']}"] = (string) $item[$sub['name']];
                            }
                        }
                    }
                } elseif (in_array($field['kind'], self::TEXT_KINDS, true) && is_string($value) && $value !== '') {
                    $units["block.{$blockId}.{$field['name']}"] = $value;
                }
            }
        }

        return $units;
    }

    /**
     * Put the translated texts in: blocks and fields follow the source, with
     * the new texts, else the translation's own, else the source's.
     *
     * @param  array<string, string>  $targets
     */
    private static function apply(Page|Entry $source, Page|Entry $translation, array $targets): void
    {
        foreach (['title' => 255, 'meta_title' => 255, 'meta_description' => 500] as $key => $max) {
            if (isset($targets[$key])) {
                $translation->{$key} = Str::limit(trim($targets[$key]), $max, '');
            }
        }

        $own = collect((array) ($translation->blocks ?? []))->keyBy(fn ($b, $i) => (string) ($b['id'] ?? 'at-'.$i));
        $blocks = [];

        foreach (array_values((array) ($source->blocks ?? [])) as $i => $block) {
            $blockId = (string) ($block['id'] ?? 'at-'.$i);
            $mine = $own[$blockId] ?? null;

            // Texts this block's translation already has.
            if ($mine && ($mine['type'] ?? null) === ($block['type'] ?? null)) {
                foreach (self::textPaths($block) as $path) {
                    if (($text = data_get($mine['data'] ?? [], $path)) !== null) {
                        data_set($block['data'], $path, $text);
                    }
                }
            }

            foreach (self::textPaths($block) as $path) {
                if (isset($targets["block.{$blockId}.{$path}"])) {
                    data_set($block['data'], $path, $targets["block.{$blockId}.{$path}"]);
                }
            }

            $blocks[] = $block;
        }

        $translation->blocks = app(BlockRenderer::class)->sanitize($blocks);

        if ($translation instanceof Entry) {
            $fields = (array) $translation->fields;

            foreach (self::textFields($source->contentType) as $field) {
                if ($field->type === 'group') {
                    $rows = (array) ($source->field($field->key) ?? []);
                    foreach ($rows as $n => $row) {
                        foreach ($field->subfields as $sub) {
                            $rows[$n][$sub->key] = $targets["field.{$field->key}.{$n}.{$sub->key}"]
                                ?? ($fields[$field->key][$n][$sub->key] ?? $row[$sub->key] ?? null);
                        }
                    }
                    $fields[$field->key] = $rows;
                } elseif (isset($targets["field.{$field->key}"])) {
                    $fields[$field->key] = $targets["field.{$field->key}"];
                }
            }

            $translation->fields = $fields;
        }
    }

    /** @return list<Field> The fields with text, not shared between languages. */
    private static function textFields(ContentType $type): array
    {
        return array_values(array_filter($type->fieldList(Languages::defaultCode()), fn ($field) => ! $field->shared
            && (in_array($field->type, self::TEXT_FIELDS, true) || $field->type === 'group')));
    }

    /** @return list<string> Paths of a block's texts in its data: "markdown", "items.0.answer". */
    private static function textPaths(array $block): array
    {
        $paths = [];

        foreach (self::blockSchemas()[$block['type'] ?? ''] ?? [] as $field) {
            if ($field['kind'] === 'items') {
                foreach (array_keys((array) ($block['data'][$field['name']] ?? [])) as $n) {
                    foreach ($field['fields'] ?? [] as $sub) {
                        if (in_array($sub['kind'], self::TEXT_KINDS, true)) {
                            $paths[] = "{$field['name']}.{$n}.{$sub['name']}";
                        }
                    }
                }
            } elseif (in_array($field['kind'], self::TEXT_KINDS, true)) {
                $paths[] = $field['name'];
            }
        }

        return $paths;
    }

    /** @return array<string, list<array<string, mixed>>> Each block type's fields. */
    private static function blockSchemas(): array
    {
        return collect(app(BlockRegistry::class)->editorSchema())->mapWithKeys(fn ($b) => [$b['type'] => $b['fields']])->all();
    }
}
