<?php

namespace App\Console\Commands;

use App\Packages\PackageException;
use App\Store\Registry;
use App\Store\StoreInstaller;
use App\Store\Updates;
use Illuminate\Console\Command;

class UpdatesCommand extends Command
{
    protected $signature = 'zeems:updates
        {packages?* : Only these, as plugin:slug or theme:slug}
        {--refresh : Fetch the registry even if the copy on disk is new}
        {--install : Install the updates}';

    protected $description = 'Check the store for plugin and theme updates, and install them';

    public function handle(Registry $registry, Updates $updates, StoreInstaller $installer): int
    {
        if ($problem = $registry->problem()) {
            $this->components->warn($problem);

            return self::SUCCESS; // Nothing to do on a site without a store.
        }

        try {
            if ($this->option('refresh')) {
                $registry->refresh();
            }

            $available = $updates->available();
        } catch (PackageException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($only = $this->argument('packages')) {
            $available = array_intersect_key($available, array_flip($only));
        }

        if ($available === []) {
            $this->components->info('Everything is up to date.');

            return self::SUCCESS;
        }

        $this->table(['Package', 'Installed', 'New'], array_map(fn ($u) => [
            $u['package']->key(), $u['installed']->version(), $u['release']->version,
        ], array_values($available)));

        if (! $this->option('install')) {
            $this->line('  Install them with --install.');

            return self::SUCCESS;
        }

        $failed = false;
        foreach ($available as $key => $update) {
            try {
                $result = $installer->update($update['type'], $update['slug']);
                $this->components->info("{$key}: {$result['from']} → {$result['manifest']->version()}");
            } catch (PackageException $e) {
                $this->components->error("{$key}: {$e->getMessage()}");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
