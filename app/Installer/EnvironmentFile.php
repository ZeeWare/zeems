<?php

namespace App\Installer;

use RuntimeException;

/**
 * Reads and updates a .env file while keeping its other lines and comments.
 */
class EnvironmentFile
{
    public function __construct(private readonly string $path) {}

    public function path(): string
    {
        return $this->path;
    }

    public function exists(): bool
    {
        return is_file($this->path);
    }

    /**
     * Create the file from a template when it is missing, and give it an
     * APP_KEY when it has none. Runs before Laravel boots, so that the
     * installer has working sessions and CSRF protection on its first request.
     */
    public static function ensure(string $path, string $template): void
    {
        if (! is_file($path)) {
            if (! is_file($template) || ! @copy($template, $path)) {
                return; // The installer's requirements step reports the unwritable file.
            }
        }

        $file = new self($path);

        if ($file->get('APP_KEY') === null || $file->get('APP_KEY') === '') {
            try {
                $file->set(['APP_KEY' => 'base64:'.base64_encode(random_bytes(32))]);
            } catch (RuntimeException) {
                // Not writable; reported by the requirements step.
            }
        }
    }

    public function get(string $key): ?string
    {
        if (! $this->exists()) {
            return null;
        }

        foreach (file($this->path, FILE_IGNORE_NEW_LINES) as $line) {
            if (preg_match('/^\s*'.preg_quote($key, '/').'\s*=(.*)$/', $line, $m)) {
                return $this->unquote(trim($m[1]));
            }
        }

        return null;
    }

    /**
     * @param  array<string, string|int|bool|null>  $values
     */
    public function set(array $values): void
    {
        $contents = $this->exists() ? (string) file_get_contents($this->path) : '';

        foreach ($values as $key => $value) {
            $line = $key.'='.self::format($value);
            $pattern = '/^\s*#?\s*'.preg_quote($key, '/').'\s*=.*$/m';

            if (preg_match('/^\s*'.preg_quote($key, '/').'\s*=.*$/m', $contents)) {
                $contents = preg_replace('/^\s*'.preg_quote($key, '/').'\s*=.*$/m', addcslashes($line, '\\$'), $contents, 1);
            } elseif (preg_match($pattern, $contents)) {
                // Uncomment a commented-out default, such as "# DB_HOST=127.0.0.1".
                $contents = preg_replace($pattern, addcslashes($line, '\\$'), $contents, 1);
            } else {
                $contents = rtrim($contents, "\n").($contents === '' ? '' : "\n").$line."\n";
            }
        }

        if (@file_put_contents($this->path, $contents, LOCK_EX) === false) {
            throw new RuntimeException("Could not write to {$this->path}.");
        }
    }

    /**
     * Format a value so that phpdotenv reads it back exactly as given.
     */
    public static function format(string|int|bool|null $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $value = (string) $value;

        if ($value === '') {
            return '';
        }

        if (preg_match('/^[A-Za-z0-9_.:\/@+=-]+$/', $value)) {
            return $value;
        }

        // Single quotes are literal in phpdotenv: no escapes, no ${} interpolation.
        if (! str_contains($value, "'") && ! str_contains($value, "\n")) {
            return "'".$value."'";
        }

        return '"'.str_replace(['\\', '"', '$', "\n"], ['\\\\', '\\"', '\\$', '\\n'], $value).'"';
    }

    private function unquote(string $value): string
    {
        if (strlen($value) >= 2 && $value[0] === "'" && str_ends_with($value, "'")) {
            return substr($value, 1, -1);
        }

        if (strlen($value) >= 2 && $value[0] === '"' && str_ends_with($value, '"')) {
            return stripcslashes(str_replace('\\$', '$', substr($value, 1, -1)));
        }

        return $value;
    }
}
