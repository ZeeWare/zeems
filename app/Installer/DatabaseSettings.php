<?php

namespace App\Installer;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The database connection details entered in the installer.
 */
final class DatabaseSettings
{
    public function __construct(
        public readonly string $driver,
        public readonly string $host = '127.0.0.1',
        public readonly int $port = 3306,
        public readonly string $database = '',
        public readonly string $username = '',
        public readonly string $password = '',
        public readonly string $prefix = '',
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $driver = (string) ($data['driver'] ?? 'mariadb');

        return new self(
            driver: $driver,
            host: (string) ($data['host'] ?? '127.0.0.1'),
            port: (int) ($data['port'] ?? 3306),
            database: $driver === 'sqlite' && blank($data['database'] ?? null)
                ? database_path('database.sqlite')
                : (string) ($data['database'] ?? ''),
            username: (string) ($data['username'] ?? ''),
            password: (string) ($data['password'] ?? ''),
            prefix: (string) ($data['prefix'] ?? ''),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * The connection config, based on Laravel's own for the same driver.
     *
     * @return array<string, mixed>
     */
    public function connectionConfig(): array
    {
        $base = config("database.connections.{$this->driver}", []);

        if ($this->driver === 'sqlite') {
            return array_merge($base, [
                'url' => null,
                'database' => $this->database,
                'prefix' => $this->prefix,
            ]);
        }

        return array_merge($base, [
            'url' => null,
            'host' => $this->host,
            'port' => $this->port,
            'database' => $this->database,
            'username' => $this->username,
            'password' => $this->password,
            'prefix' => $this->prefix,
        ]);
    }

    /**
     * The lines the installer writes to .env.
     *
     * @return array<string, string|int>
     */
    public function environment(): array
    {
        if ($this->driver === 'sqlite') {
            return [
                'DB_CONNECTION' => 'sqlite',
                'DB_DATABASE' => $this->database,
                'DB_PREFIX' => $this->prefix,
            ];
        }

        return [
            'DB_CONNECTION' => $this->driver,
            'DB_HOST' => $this->host,
            'DB_PORT' => $this->port,
            'DB_DATABASE' => $this->database,
            'DB_USERNAME' => $this->username,
            'DB_PASSWORD' => $this->password,
            'DB_PREFIX' => $this->prefix,
        ];
    }

    /**
     * Create the SQLite file if needed, then try to connect.
     *
     * @return string|null The error message, or null when the connection works.
     */
    public function test(): ?string
    {
        if ($this->driver === 'sqlite') {
            $dir = dirname($this->database);

            if (! is_dir($dir) || ! is_writable($dir)) {
                return __('installer.database.sqlite_dir_not_writable', ['dir' => $dir]);
            }

            if (! is_file($this->database)) {
                touch($this->database);
            }
        }

        $name = 'zeems_install_test';
        config(["database.connections.$name" => $this->connectionConfig()]);

        try {
            DB::connection($name)->getPdo();
            DB::connection($name)->select('select 1');

            return null;
        } catch (Throwable $e) {
            return $e->getMessage();
        } finally {
            DB::purge($name);
        }
    }
}
