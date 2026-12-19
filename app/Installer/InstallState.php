<?php

namespace App\Installer;

/**
 * Knows whether ZeeMS has been installed, through a lock file the installer
 * writes as its last step.
 */
class InstallState
{
    public function __construct(private readonly string $lockPath) {}

    public static function fromConfig(): self
    {
        return new self(config('zeems.lock_path'));
    }

    public function isInstalled(): bool
    {
        return is_file($this->lockPath);
    }

    public function markInstalled(string $version): void
    {
        $dir = dirname($this->lockPath);

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($this->lockPath, json_encode([
            'version' => $version,
            'installed_at' => now()->toIso8601String(),
        ], JSON_PRETTY_PRINT)."\n");
    }

    /**
     * @return array{version?: string, installed_at?: string}|null
     */
    public function info(): ?array
    {
        return $this->isInstalled() ? json_decode((string) file_get_contents($this->lockPath), true) : null;
    }
}
