<?php

namespace App\Store;

use App\Packages\PackageType;
use Illuminate\Support\Facades\Process;

/**
 * Checks that an installed plugin or theme loads, in a new PHP process: the
 * request doing the update has the old version's classes loaded already,
 * and a fatal error in the new code must not take that request down with it.
 */
class HealthCheck
{
    /** Why the package does not load, or null when it does. */
    public function check(PackageType $type, string $slug): ?string
    {
        if (! config('zeems.store.health_check', true)) {
            return null;
        }

        $result = Process::path(base_path())
            ->env([
                'ZEEMS_PLUGINS_PATH' => (string) config('zeems.plugins.path'),
                'ZEEMS_THEMES_PATH' => (string) config('zeems.themes.path'),
            ])
            ->timeout(60)
            ->run([PHP_BINARY, 'artisan', 'zeems:check-package', $type->value, $slug, '--no-ansi']);

        if ($result->successful()) {
            return null;
        }

        $output = trim($result->output()."\n".$result->errorOutput());

        return mb_strimwidth($output !== '' ? $output : 'exit code '.$result->exitCode(), 0, 1000, '…');
    }
}
