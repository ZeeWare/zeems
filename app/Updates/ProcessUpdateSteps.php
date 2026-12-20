<?php

namespace App\Updates;

use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * The steps of an update as artisan commands in new PHP processes, run in
 * the ZeeMS folder. Symfony's Process is used directly, and loaded in
 * prepare(), so nothing has to be loaded from the new files to run them.
 */
class ProcessUpdateSteps implements UpdateSteps
{
    private ?string $php = null;

    public function prepare(string $root): ?string
    {
        $this->php = trim((string) config('zeems.updates.php')) ?: ((new PhpExecutableFinder)->find(false) ?: null);

        if ($this->php === null) {
            return __('admin.updates.errors.no_php');
        }

        // Also loads every class the later steps need.
        $error = $this->artisan($root, ['--version'], 60);

        return $error === null ? null : __('admin.updates.errors.php_failed', ['php' => $this->php, 'error' => $error]);
    }

    public function down(): bool
    {
        if (app()->maintenanceMode()->active()) {
            return false;
        }

        Artisan::call('down', ['--retry' => 60, '--refresh' => 30]);

        return true;
    }

    public function up(): void
    {
        app()->maintenanceMode()->deactivate();
        @unlink(storage_path('framework/maintenance.php'));
    }

    public function finish(string $root, string $version, bool $recache): ?string
    {
        $steps = [
            [['migrate', '--force'], 600],
            [['optimize:clear'], 120],
        ];

        if ($recache) {
            $steps[] = [['optimize'], 120];
        }

        if (config('zeems.updates.health_check', true)) {
            $steps[] = [['zeems:check-site', '--expect-version='.$version], 120];
        }

        foreach ($steps as [$arguments, $timeout]) {
            if ($error = $this->artisan($root, $arguments, $timeout)) {
                return 'php artisan '.implode(' ', $arguments).': '.$error;
            }
        }

        return null;
    }

    public function afterRollback(string $root, bool $recache): void
    {
        $this->artisan($root, ['optimize:clear'], 120);

        if ($recache) {
            $this->artisan($root, ['optimize'], 120);
        }
    }

    /** Run an artisan command. What went wrong, or null. */
    private function artisan(string $root, array $arguments, int $timeout): ?string
    {
        try {
            $process = new Process([$this->php ?? 'php', 'artisan', ...$arguments, '--no-interaction', '--no-ansi'], $root, null, null, $timeout);
            $process->run();
        } catch (Throwable $e) {
            return $e->getMessage();
        }

        if ($process->isSuccessful()) {
            return null;
        }

        $output = trim($process->getOutput()."\n".$process->getErrorOutput());

        return mb_strimwidth($output !== '' ? $output : 'exit code '.$process->getExitCode(), 0, 1500, '…');
    }
}
