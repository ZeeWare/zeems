<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Checks that the site works: the database answers, and the home page and
 * the admin's sign-in page render without an error. Run after an update of
 * ZeeMS, while the site is in maintenance mode, so maintenance mode is
 * ignored here.
 */
class CheckSiteCommand extends Command
{
    protected $signature = 'zeems:check-site {--expect-version= : Fail unless this is the ZeeMS version}';

    protected $description = 'Check that the site answers, e.g. after an update';

    public function handle(): int
    {
        $expected = (string) $this->option('expect-version');

        if ($expected !== '' && config('zeems.version') !== $expected) {
            return $this->problem('ZeeMS is version '.config('zeems.version').", not {$expected}.");
        }

        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            return $this->problem('The database does not answer: '.$e->getMessage());
        }

        $this->laravel->instance(MaintenanceMode::class, new class implements MaintenanceMode
        {
            public function activate(array $payload): void {}

            public function deactivate(): void {}

            public function active(): bool
            {
                return false;
            }

            public function data(): array
            {
                return [];
            }
        });

        $kernel = $this->laravel->make(Kernel::class);

        foreach (['/', '/admin/login'] as $path) {
            try {
                $request = Request::create($path, 'GET', server: ['HTTP_HOST' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost']);
                $response = $kernel->handle($request);
                $kernel->terminate($request, $response);
            } catch (Throwable $e) {
                return $this->problem("{$path}: ".$e->getMessage());
            }

            if ($response->getStatusCode() >= 500) {
                $error = isset($response->exception) && $response->exception instanceof Throwable
                    ? $response->exception->getMessage().' ('.$response->exception->getFile().':'.$response->exception->getLine().')'
                    : 'HTTP '.$response->getStatusCode();

                return $this->problem("{$path}: {$error}");
            }

            $this->components->twoColumnDetail($path, 'HTTP '.$response->getStatusCode());
        }

        $this->components->info('ZeeMS '.config('zeems.version').' works.');

        return self::SUCCESS;
    }

    private function problem(string $message): int
    {
        $this->components->error($message);

        return self::FAILURE;
    }
}
