<?php

namespace App\Console\Commands;

use App\Installer\InstallState;
use App\Static\StaticSite;
use App\Static\StaticSiteBuilder;
use Illuminate\Console\Command;
use Throwable;

class BuildCommand extends Command
{
    protected $signature = 'zeems:build
        {--url= : The address the static site is published at (default: from the settings)}
        {--if-needed : Only build when content changed or a scheduled page went live}
        {--force : Build even when the site is in dynamic mode}';

    protected $description = 'Render the site to static HTML files';

    public function handle(StaticSiteBuilder $builder): int
    {
        if (! InstallState::fromConfig()->isInstalled()) {
            $this->components->error('ZeeMS is not installed yet. Run zeems:install first.');

            return self::FAILURE;
        }

        if (! StaticSite::enabled() && ! $this->option('force')) {
            if ($this->option('if-needed')) {
                return self::SUCCESS; // Quiet when run by the scheduler.
            }

            $this->components->error('The site is in dynamic mode. Switch to static mode in the settings, or pass --force.');

            return self::FAILURE;
        }

        if ($this->option('if-needed') && ! StaticSite::needsBuild()) {
            return self::SUCCESS;
        }

        try {
            $result = $builder->build($this->option('url'), fn (string $path) => $this->output->isVerbose() ? $this->line("  $path") : null);
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($result->warnings as $warning) {
            $this->components->warn($warning);
        }

        $this->components->info(sprintf(
            'Built %d pages (%d files) for %s in %.2fs → %s',
            $result->pages, $result->files, $result->baseUrl, $result->seconds, $result->path,
        ));

        return self::SUCCESS;
    }
}
