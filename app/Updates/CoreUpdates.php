<?php

namespace App\Updates;

use App\Models\Setting;
use App\Packages\PackageManifest;
use App\Plugins\PluginManager;
use App\Plugins\PluginManifest;
use App\Plugins\Version;
use App\Store\RegistryRelease;
use App\Theme\ThemeManager;
use App\Theme\ThemeManifest;
use Throwable;

/**
 * Which version of ZeeMS runs, whether a newer one exists, and how this
 * site is updated.
 */
class CoreUpdates
{
    public const METHODS = ['zip', 'git', 'composer', 'none'];

    public function __construct(
        private readonly ReleaseFeed $feed,
        private readonly PluginManager $plugins,
        private readonly ThemeManager $themes,
    ) {}

    public function current(): string
    {
        return (string) config('zeems.version');
    }

    /**
     * How this site is updated: "zip" from the admin, "git" or "composer"
     * by hand (the admin only tells), or "none" (no checks at all).
     */
    public function method(): string
    {
        $method = strtolower(trim((string) config('zeems.updates.method', 'auto')));

        if (in_array($method, self::METHODS, true)) {
            return $method;
        }

        return file_exists(rtrim((string) config('zeems.updates.root'), '/').'/.git') ? 'git' : 'zip';
    }

    public function enabled(): bool
    {
        return $this->method() !== 'none' && $this->feed->problem() === null;
    }

    /**
     * The newest release that runs on this server and is newer than this
     * one, with every release since this one.
     *
     * @param  bool  $online  Fetch the feed if the copy on disk is old.
     * @return array{release: RegistryRelease, changes: list<RegistryRelease>, security: bool}|null
     */
    public function available(bool $online = true): ?array
    {
        if ($this->method() === 'none') {
            return null;
        }

        $releases = $online ? $this->feed->releases() : $this->feed->cachedReleases();

        foreach ($releases as $release) {
            if (! $this->isNewer($release) || $release->incompatibility() !== null) {
                continue;
            }

            $changes = array_values(array_filter($releases, fn (RegistryRelease $r) => $this->isNewer($r) && version_compare($r->version, $release->version, '<=')));

            return [
                'release' => $release,
                'changes' => $changes,
                'security' => array_filter($changes, fn (RegistryRelease $r) => $r->security()) !== [],
            ];
        }

        return null;
    }

    /** The same as available(), from the copy on disk; null rather than an error. For every admin page. */
    public function cached(): ?array
    {
        try {
            return $this->enabled() ? $this->available(false) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The newest release that cannot be installed here, when it is newer
     * than what can, with the reason (usually the PHP version).
     *
     * @return array{release: RegistryRelease, reason: string}|null
     */
    public function blocked(bool $online = true): ?array
    {
        if ($this->method() === 'none') {
            return null;
        }

        $releases = $online ? $this->feed->releases() : $this->feed->cachedReleases();
        $newest = $releases[0] ?? null;

        if ($newest && $this->isNewer($newest) && ($reason = $newest->incompatibility())) {
            return ['release' => $newest, 'reason' => $reason];
        }

        return null;
    }

    /**
     * What automatic updates may install: the newest release with the same
     * major and minor version as this one (1.2.3 → 1.2.4), when they are
     * turned on.
     */
    public function automatic(): ?RegistryRelease
    {
        if (! $this->autoEnabled() || $this->method() !== 'zip') {
            return null;
        }

        foreach ($this->feed->releases() as $release) {
            if ($this->isNewer($release) && $release->incompatibility() === null && self::isPatch($this->current(), $release->version)) {
                return $release;
            }
        }

        return null;
    }

    public function autoEnabled(): bool
    {
        return (bool) Setting::get('updates.auto', false);
    }

    /** Whether $to only changes the last number of $from, e.g. 1.2.3 → 1.2.4. */
    public static function isPatch(string $from, string $to): bool
    {
        $minor = fn (string $v) => preg_match('/^v?(\d+)\.(\d+)/', $v, $m) ? $m[1].'.'.$m[2] : null;

        return $minor($from) !== null && $minor($from) === $minor($to) && version_compare($to, $from, '>');
    }

    /**
     * Installed plugins and themes that say they do not work with $version.
     *
     * @return list<array{package: PackageManifest, constraint: string}>
     */
    public function incompatiblePackages(string $version): array
    {
        $found = [];
        $packages = [
            ...array_values(array_filter($this->plugins->all(), fn ($p) => $p instanceof PluginManifest)),
            ...array_values($this->themes->valid()),
        ];

        foreach ($packages as $package) {
            $constraint = $package instanceof PluginManifest || $package instanceof ThemeManifest ? ($package->requires()['zeems'] ?? null) : null;

            if (is_string($constraint) && $constraint !== '' && ! Version::satisfies($version, $constraint)) {
                $found[] = ['package' => $package, 'constraint' => $constraint];
            }
        }

        return $found;
    }

    public function feed(): ReleaseFeed
    {
        return $this->feed;
    }

    private function isNewer(RegistryRelease $release): bool
    {
        return version_compare($release->version, $this->current(), '>');
    }
}
