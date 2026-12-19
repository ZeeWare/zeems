<?php

namespace App\Store;

use App\Packages\Requirements;
use Illuminate\Support\Carbon;
use Throwable;

/** One version of a package in the registry. */
final class RegistryRelease
{
    /** @param  array<string, mixed>  $data */
    private function __construct(
        public readonly string $version,
        public readonly string $download,
        public readonly string $sha256,
        public readonly string $signature,
        private readonly array $data,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  callable(string): ?string  $resolve  Turns the download address into an absolute one.
     */
    public static function fromArray(array $data, callable $resolve): ?self
    {
        $version = $data['version'] ?? null;
        $sha256 = strtolower((string) ($data['sha256'] ?? ''));
        $download = is_string($data['download'] ?? null) ? $resolve($data['download']) : null;

        if (! is_string($version) || ! preg_match('/^\d+\.\d+(\.\d+)?([-+][0-9A-Za-z.-]+)?$/', $version)
            || ! preg_match('/^[a-f0-9]{64}$/', $sha256) || ! is_string($data['signature'] ?? null) || $download === null) {
            return null;
        }

        return new self($version, $download, $sha256, $data['signature'], $data);
    }

    /** @return array{zeems?: string, php?: string, extensions?: list<string>} */
    public function requires(): array
    {
        return is_array($this->data['requires'] ?? null) ? $this->data['requires'] : [];
    }

    public function incompatibility(): ?string
    {
        return Requirements::check($this->requires());
    }

    public function changelog(): string
    {
        $text = $this->data['changelog'] ?? null;

        return is_string($text) || is_array($text) ? Requirements::localized($text) : '';
    }

    public function released(): ?Carbon
    {
        try {
            return is_string($this->data['released'] ?? null) ? Carbon::parse($this->data['released']) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Fixes a security problem: shown clearly, and installed first. */
    public function security(): bool
    {
        return ($this->data['security'] ?? false) === true;
    }

    public function size(): ?int
    {
        return is_int($this->data['size'] ?? null) ? $this->data['size'] : null;
    }
}
