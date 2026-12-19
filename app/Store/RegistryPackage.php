<?php

namespace App\Store;

use App\Packages\PackageType;
use App\Packages\Requirements;

/** A plugin or theme in the registry, with its releases, newest first. */
final class RegistryPackage
{
    public const SLUG_PATTERN = '/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/';

    /**
     * @param  list<RegistryRelease>  $releases
     * @param  array<string, mixed>  $data
     */
    private function __construct(
        public readonly PackageType $type,
        public readonly string $slug,
        public readonly array $releases,
        private readonly array $data,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  callable(string): ?string  $resolve
     */
    public static function fromArray(array $data, callable $resolve): ?self
    {
        $type = PackageType::tryFrom((string) ($data['type'] ?? ''));
        $slug = $data['slug'] ?? null;

        if (! $type || ! is_string($slug) || ! preg_match(self::SLUG_PATTERN, $slug) || strlen($slug) > 64
            || (! is_string($data['name'] ?? null) && ! is_array($data['name'] ?? null))) {
            return null;
        }

        $releases = [];
        foreach ((array) ($data['releases'] ?? []) as $release) {
            if (is_array($release) && ($release = RegistryRelease::fromArray($release, $resolve))) {
                $releases[$release->version] = $release;
            }
        }

        if ($releases === []) {
            return null;
        }

        uksort($releases, fn ($a, $b) => version_compare($b, $a));

        // Pictures are shown in the browser, so only web addresses are kept.
        $picture = fn ($url) => is_string($url) && ($url = $resolve($url)) && preg_match('~^https?://~', $url) ? $url : null;
        $icon = $picture($data['icon'] ?? null);
        $screenshots = array_values(array_filter(array_map($picture, (array) ($data['screenshots'] ?? []))));

        return new self($type, $slug, array_values($releases), ['icon' => $icon, 'screenshots' => $screenshots] + $data);
    }

    public function key(): string
    {
        return $this->type->value.':'.$this->slug;
    }

    public function name(): string
    {
        return Requirements::localized($this->data['name']);
    }

    public function description(): string
    {
        return Requirements::localized(is_string($this->data['description'] ?? null) || is_array($this->data['description'] ?? null) ? $this->data['description'] : '');
    }

    /** A longer text for the package's page, falling back to the description. */
    public function details(): string
    {
        $text = $this->data['details'] ?? null;

        return is_string($text) || is_array($text) ? Requirements::localized($text) : $this->description();
    }

    public function author(): string
    {
        return is_string($this->data['author'] ?? null) ? $this->data['author'] : '';
    }

    public function homepage(): ?string
    {
        $url = $this->data['homepage'] ?? null;

        return is_string($url) && preg_match('~^https?://~', $url) ? $url : null;
    }

    public function license(): string
    {
        return is_string($this->data['license'] ?? null) ? $this->data['license'] : '';
    }

    /** Reviewed by the registry's maintainers. */
    public function verified(): bool
    {
        return ($this->data['verified'] ?? false) === true;
    }

    /** @return list<string> */
    public function categories(): array
    {
        return array_values(array_filter((array) ($this->data['categories'] ?? []), fn ($c) => is_string($c) && preg_match('/^[a-z0-9-]+$/', $c)));
    }

    public function icon(): ?string
    {
        return $this->data['icon'];
    }

    /** @return list<string> */
    public function screenshots(): array
    {
        return $this->data['screenshots'];
    }

    public function latest(): RegistryRelease
    {
        return $this->releases[0];
    }

    /** The newest release that runs on this server. */
    public function latestCompatible(): ?RegistryRelease
    {
        foreach ($this->releases as $release) {
            if ($release->incompatibility() === null) {
                return $release;
            }
        }

        return null;
    }

    public function release(string $version): ?RegistryRelease
    {
        foreach ($this->releases as $release) {
            if ($release->version === $version) {
                return $release;
            }
        }

        return null;
    }

    /**
     * Releases newer than $version, newest first: what an update brings.
     *
     * @return list<RegistryRelease>
     */
    public function newerThan(string $version, ?string $upTo = null): array
    {
        return array_values(array_filter($this->releases, fn (RegistryRelease $r) => version_compare($r->version, $version, '>')
            && ($upTo === null || version_compare($r->version, $upTo, '<='))));
    }

    public function matches(string $query): bool
    {
        $query = mb_strtolower(trim($query));

        if ($query === '') {
            return true;
        }

        $haystack = mb_strtolower(implode(' ', [$this->slug, $this->name(), $this->description(), $this->author(), ...$this->categories()]));

        foreach (preg_split('/\s+/', $query) as $word) {
            if (! str_contains($haystack, $word)) {
                return false;
            }
        }

        return true;
    }
}
