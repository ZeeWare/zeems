<?php

namespace App\Console\Commands;

use App\Installer\InstallState;
use App\Static\Deploy\Deployer;
use App\Static\StaticSite;
use App\Static\StaticSiteBuilder;
use Illuminate\Console\Command;
use Throwable;

class BuildCommand extends Command
{
    protected $signature = 'zeems:build
        {--url= : The address the static site is published at (default: from the settings)}
        {--if-needed : Only build when content changed or a scheduled page went live}
        {--full : Render every page, not only what changed since the last build}
        {--force : Build even when the site is in dynamic mode}
        {--deploy : Send the site to the deploy target afterwards, even when automatic sending is off}
        {--no-deploy : Do not send the site, even when automatic sending is on}';

    protected $description = 'Render the site to static HTML files';

    public function handle(StaticSiteBuilder $builder, Deployer $deployer): int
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
            $result = $builder->build($this->option('url'), fn (string $path) => $this->output->isVerbose() ? $this->line("  $path") : null, (bool) $this->option('full'));
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($result->warnings as $warning) {
            $this->components->warn($warning);
        }

        $this->components->info($result->incremental
            ? sprintf('Rendered %d changed pages (%d files written, %d removed) for %s in %.2fs → %s',
                $result->pages, $result->files, $result->removed, $result->baseUrl, $result->seconds, $result->path)
            : sprintf('Built %d pages (%d files) for %s in %.2fs → %s',
                $result->pages, $result->files, $result->baseUrl, $result->seconds, $result->path));

        $send = $this->option('deploy') || ($deployer->automatic() && ! $this->option('no-deploy'));

        return $send ? $this->call('zeems:deploy') : self::SUCCESS;
    }
}
