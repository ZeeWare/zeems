<?php

namespace App\Console\Commands;

use App\Installer\DatabaseSettings;
use App\Installer\Installer;
use App\Installer\InstallState;
use App\Installer\Requirements;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Throwable;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * The installer for the terminal and for CI. Asks for anything not given as an option.
 */
class InstallCommand extends Command
{
    protected $signature = 'zeems:install
        {--db-driver= : mariadb, mysql or sqlite}
        {--db-host=127.0.0.1}
        {--db-port=3306}
        {--db-database= : Database name, or the file path for SQLite}
        {--db-username=}
        {--db-password=}
        {--db-prefix=}
        {--site-name=}
        {--site-url=}
        {--locale=}
        {--timezone=}
        {--mode= : dynamic or static}
        {--admin-name=}
        {--admin-email=}
        {--admin-password=}';

    protected $description = 'Install ZeeMS: set up the database, the site and the first administrator';

    public function handle(): int
    {
        if (InstallState::fromConfig()->isInstalled()) {
            $this->components->error('ZeeMS is already installed.');

            return self::FAILURE;
        }

        $requirements = new Requirements(config('zeems.env_path'));

        foreach ($requirements->check() as $check) {
            if (! $check['ok']) {
                $check['required']
                    ? $this->components->error("Requirement not met: {$check['label']}")
                    : $this->components->warn("Recommended: {$check['label']}");
            }
        }

        if (! $requirements->passes()) {
            return self::FAILURE;
        }

        $driver = $this->choose('db-driver', 'Database type', config('zeems.database_drivers'), 'mariadb');
        $isSqlite = $driver === 'sqlite';

        $database = [
            'driver' => $driver,
            'host' => $isSqlite ? null : $this->value('db-host', 'Database host', '127.0.0.1'),
            'port' => $isSqlite ? null : $this->value('db-port', 'Database port', '3306'),
            'database' => $isSqlite
                ? ($this->value('db-database', 'Database file', database_path('database.sqlite')))
                : $this->value('db-database', 'Database name', 'zeems'),
            'username' => $isSqlite ? null : $this->value('db-username', 'Database username', ''),
            'password' => $isSqlite ? null : ($this->option('db-password') ?? ($this->input->isInteractive() ? password('Database password') : '')),
            'prefix' => $this->option('db-prefix') ?? '',
        ];

        $site = [
            'name' => $this->value('site-name', 'Site name', 'ZeeMS'),
            'url' => $this->value('site-url', 'Site URL', config('app.url')),
            'locale' => $this->choose('locale', 'Language', config('zeems.locales'), 'en'),
            'timezone' => $this->value('timezone', 'Time zone', 'UTC'),
            'mode' => $this->choose('mode', 'Rendering mode', ['dynamic' => 'Dynamic', 'static' => 'Static'], 'dynamic'),
        ];

        $admin = [
            'name' => $this->value('admin-name', 'Administrator name', ''),
            'email' => $this->value('admin-email', 'Administrator email', ''),
            'password' => $this->option('admin-password') ?? ($this->input->isInteractive() ? password('Administrator password', hint: 'At least 10 characters.') : ''),
        ];

        $validator = Validator::make(compact('database', 'site', 'admin'), [
            'database.driver' => ['required', Rule::in(array_keys(config('zeems.database_drivers')))],
            'database.host' => [Rule::requiredIf(! $isSqlite), 'nullable', 'string'],
            'database.port' => [Rule::requiredIf(! $isSqlite), 'nullable', 'integer', 'between:1,65535'],
            'database.database' => [Rule::requiredIf(! $isSqlite), 'nullable', 'string'],
            'database.username' => [Rule::requiredIf(! $isSqlite), 'nullable', 'string'],
            'database.prefix' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9_]*$/'],
            'site.name' => ['required', 'string', 'max:120'],
            'site.url' => ['required', 'url'],
            'site.locale' => ['required', Rule::in(array_keys(config('zeems.locales')))],
            'site.timezone' => ['required', 'timezone'],
            'site.mode' => ['required', Rule::in(config('zeems.modes'))],
            'admin.name' => ['required', 'string', 'max:255'],
            'admin.email' => ['required', 'email'],
            'admin.password' => ['required', Password::min(10)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        try {
            $this->components->task('Installing ZeeMS', fn () => Installer::fromConfig()->install(
                DatabaseSettings::fromArray($database), $site, $admin,
            ));
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info('ZeeMS is installed. Sign in at '.rtrim($site['url'], '/').'/admin');

        return self::SUCCESS;
    }

    /**
     * Like value(), for a choice between fixed options.
     *
     * @param  array<string, string>  $options
     */
    private function choose(string $option, string $label, array $options, string $default): string
    {
        $value = $this->option($option);

        if ($value !== null) {
            return (string) $value;
        }

        return $this->input->isInteractive() ? (string) select($label, $options, $default) : $default;
    }

    /**
     * The option's value, else a prompt (or the default when not interactive).
     */
    private function value(string $option, string $label, string $default): string
    {
        $value = $this->option($option);

        if ($value !== null) {
            return (string) $value;
        }

        return $this->input->isInteractive() ? text($label, default: $default) : $default;
    }
}
