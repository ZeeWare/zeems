<?php

namespace App\Jobs;

use App\Static\Deploy\Deployer;
use App\Static\StaticSite;
use App\Static\StaticSiteBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Rebuilds the static site. Dispatched after content changes in static mode.
 */
class BuildStaticSite implements ShouldQueue
{
    use Queueable;

    public function handle(StaticSiteBuilder $builder, Deployer $deployer): void
    {
        if (! StaticSite::enabled()) {
            return;
        }

        try {
            $builder->build();
        } catch (Throwable $e) {
            // The previous build stays online; the admin shows the site as out of date.
            Log::error('Static build failed: '.$e->getMessage(), ['exception' => $e]);

            return;
        }

        $deployer->deployIfAutomatic();
    }
}
