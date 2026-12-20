<?php

namespace App\Installer;

/**
 * The server checks shown on the installer's first step.
 */
class Requirements
{
    public const MIN_PHP = '8.3.0';

    /** PHP extensions Laravel and ZeeMS cannot run without. */
    private const REQUIRED_EXTENSIONS = [
        'ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'mbstring',
        'openssl', 'pcre', 'pdo', 'session', 'tokenizer', 'xml',
    ];

    /** PHP extensions that upcoming features (media, plugins, updates) use. */
    private const RECOMMENDED_EXTENSIONS = ['intl', 'zip', 'ftp', 'opcache' => 'Zend OPcache'];

    public function __construct(private readonly string $envPath) {}

    /**
     * @return list<array{key: string, label: string, ok: bool, required: bool, detail: string}>
     */
    public function check(): array
    {
        $checks = [];

        $checks[] = $this->result(
            'php', 'PHP >= '.self::MIN_PHP,
            version_compare(PHP_VERSION, self::MIN_PHP, '>='),
            true, PHP_VERSION,
        );

        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            $checks[] = $this->result("ext-$ext", "ext-$ext", extension_loaded($ext), true);
        }

        $checks[] = $this->result(
            'ext-pdo-driver', 'pdo_mysql / pdo_sqlite',
            extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite'),
            true, implode(', ', array_filter(['pdo_mysql', 'pdo_sqlite'], 'extension_loaded')),
        );

        $checks[] = $this->result(
            'ext-image', 'ext-gd / ext-imagick',
            extension_loaded('gd') || extension_loaded('imagick'),
            false,
        );

        foreach (self::RECOMMENDED_EXTENSIONS as $key => $ext) {
            $name = is_string($key) ? $key : $ext;
            $checks[] = $this->result("ext-$name", "ext-$name", extension_loaded($ext), false);
        }

        foreach (['storage', 'bootstrap/cache'] as $dir) {
            $checks[] = $this->result(
                "writable-$dir", $dir.'/', is_writable(base_path($dir)), true, 'writable',
            );
        }

        $envWritable = is_file($this->envPath) ? is_writable($this->envPath) : is_writable(dirname($this->envPath));
        $checks[] = $this->result('writable-env', basename($this->envPath), $envWritable, true, 'writable');

        $checks[] = $this->result(
            'memory-limit', 'memory_limit >= 128M',
            $this->memoryLimitBytes() === -1 || $this->memoryLimitBytes() >= 128 * 1024 * 1024,
            false, (string) ini_get('memory_limit'),
        );

        return $checks;
    }

    /**
     * True when every required check passes.
     */
    public function passes(): bool
    {
        foreach ($this->check() as $check) {
            if ($check['required'] && ! $check['ok']) {
                return false;
            }
        }

        return true;
    }

    private function result(string $key, string $label, bool $ok, bool $required, string $detail = ''): array
    {
        return compact('key', 'label', 'ok', 'required', 'detail');
    }

    private function memoryLimitBytes(): int
    {
        $limit = trim((string) ini_get('memory_limit'));

        if ($limit === '-1') {
            return -1;
        }

        $value = (int) $limit;

        return match (strtolower(substr($limit, -1))) {
            'g' => $value * 1024 ** 3,
            'm' => $value * 1024 ** 2,
            'k' => $value * 1024,
            default => $value,
        };
    }
}
