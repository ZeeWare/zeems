<?php

namespace App\Mcp;

/**
 * Checks tool arguments against the subset of JSON Schema that tools use:
 * type (string, integer, number, boolean, array, object, null, or a list of
 * them), enum, minimum, maximum, minLength, maxLength, maxItems, items and
 * properties. Unknown arguments are refused, so a typo is not silently
 * ignored.
 */
final class Schema
{
    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, array<string, mixed>>  $properties
     * @param  list<string>  $required
     *
     * @throws ToolError
     */
    public static function check(array $arguments, array $properties, array $required = []): void
    {
        $errors = [];

        foreach ($required as $name) {
            if (! array_key_exists($name, $arguments)) {
                $errors[] = "\"{$name}\" is required.";
            }
        }

        foreach ($arguments as $name => $value) {
            if (! isset($properties[$name])) {
                $errors[] = "Unknown argument \"{$name}\". Known arguments: ".(implode(', ', array_keys($properties)) ?: 'none').'.';

                continue;
            }

            array_push($errors, ...self::value((string) $name, $value, $properties[$name]));
        }

        if ($errors !== []) {
            throw new ToolError('Invalid arguments: '.implode(' ', $errors));
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private static function value(string $path, mixed $value, array $schema): array
    {
        $types = (array) ($schema['type'] ?? []);

        if ($types !== [] && ! array_filter($types, fn ($type) => self::is($value, $type))) {
            return ["\"{$path}\" must be ".implode(' or ', $types).'.'];
        }

        if ($value === null) {
            return [];
        }

        $errors = [];

        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            $errors[] = "\"{$path}\" must be one of: ".implode(', ', array_map(fn ($v) => json_encode($v), $schema['enum'])).'.';
        }

        if (is_string($value)) {
            if (isset($schema['maxLength']) && mb_strlen($value) > $schema['maxLength']) {
                $errors[] = "\"{$path}\" may be at most {$schema['maxLength']} characters.";
            }
            if (isset($schema['minLength']) && mb_strlen($value) < $schema['minLength']) {
                $errors[] = "\"{$path}\" must be at least {$schema['minLength']} characters.";
            }
        }

        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                $errors[] = "\"{$path}\" must be at least {$schema['minimum']}.";
            }
            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                $errors[] = "\"{$path}\" must be at most {$schema['maximum']}.";
            }
        }

        if (is_array($value) && array_is_list($value)) {
            if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
                $errors[] = "\"{$path}\" may have at most {$schema['maxItems']} items.";
            }
            if (isset($schema['items'])) {
                foreach ($value as $i => $item) {
                    array_push($errors, ...self::value("{$path}[{$i}]", $item, $schema['items']));
                }
            }
        } elseif (is_array($value) && isset($schema['properties'])) {
            foreach ($value as $key => $item) {
                if (isset($schema['properties'][$key])) {
                    array_push($errors, ...self::value("{$path}.{$key}", $item, $schema['properties'][$key]));
                }
            }
        }

        return $errors;
    }

    private static function is(mixed $value, string $type): bool
    {
        return match ($type) {
            'string' => is_string($value),
            'integer' => is_int($value) || (is_float($value) && floor($value) === $value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'array' => is_array($value) && array_is_list($value),
            'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
            'null' => $value === null,
            default => true,
        };
    }
}
