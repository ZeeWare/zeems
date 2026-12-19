<?php

namespace App\Console\Commands;

use App\Packages\PackageException;
use App\Updates\CoreUpdates;
use App\Updates\Updater;
use Illuminate\Console\Command;

class SelfUpdateCommand extends Command
{
    protected $signature = 'zeems:self-update
        {--check : Only show whether a new version exists}
        {--refresh : Fetch the list of releases even if the copy on disk is new}
        {--auto : Install only what automatic updates may (patch releases, when turned on)}';

    protected $description = 'Update ZeeMS to the newest version';

    public function handle(CoreUpdates $updates, Updater $updater): int
    {
        if ($updates->method() === 'none') {
            $this->components->info('Update checks are turned off (ZEEMS_UPDATES_METHOD=none).');

            return self::SUCCESS;
        }

        if ($problem = $updates->feed()->problem()) {
            $this->components->warn($problem);

            return self::SUCCESS; // Nothing to do on a site without a feed.
        }

        try {
            if ($this->option('refresh')) {
                $updates->feed()->refresh();
            }

            $available = $updates->available();
            $blocked = $updates->blocked();
        } catch (PackageException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($blocked && (! $available || version_compare($blocked['release']->version, $available['release']->version, '>'))) {
            $this->components->warn("ZeeMS {$blocked['release']->version} exists, but cannot be installed here: {$blocked['reason']}");
        }

        if (! $available) {
            $this->components->info('ZeeMS '.$updates->current().' is the newest version.');

            return self::SUCCESS;
        }

        $release = $available['release'];
        $this->components->twoColumnDetail('Installed', $updates->current());
        $this->components->twoColumnDetail('New', $release->version.($available['security'] ? ' (security update)' : ''));

        foreach ($available['changes'] as $change) {
            $this->line("  <options=bold>{$change->version}</>".($change->security() ? ' <fg=red>security</>' : ''));
            foreach (preg_split('/\R/', trim($change->changelog())) as $line) {
                $this->line('    '.$line);
            }
        }

        foreach ($updates->incompatiblePackages($release->version) as $item) {
            $this->components->warn("{$item['package']->type()->label()} {$item['package']->name()} needs ZeeMS {$item['constraint']}.");
        }

        if ($this->option('check')) {
            return self::SUCCESS;
        }

        if ($updates->method() !== 'zip') {
            $this->newLine();
            $this->line('  '.strip_tags(str_replace('<br>', "\n  ", __('admin.updates.how.'.$updates->method(), [], 'en'))));

            return self::SUCCESS;
        }

        if ($this->option('auto')) {
            $release = $updates->automatic();

            if (! $release) {
                $this->components->info($updates->autoEnabled()
                    ? 'No update can be installed automatically: newer versions are installed from the admin or without --auto.'
                    : 'Automatic updates are turned off.');

                return self::SUCCESS;
            }
        }

        $this->components->info("Updating ZeeMS to {$release->version}. The site is in maintenance mode meanwhile.");

        try {
            $updater->update($release);
        } catch (PackageException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("ZeeMS was updated to {$release->version}.");

        return self::SUCCESS;
    }
}
