<?php

namespace App\Installer;

use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Performs the installation. Used by both the web wizard and `zeems:install`.
 */
class Installer
{
    public function __construct(
        private readonly EnvironmentFile $env,
        private readonly InstallState $state,
    ) {}

    public static function fromConfig(): self
    {
        return new self(new EnvironmentFile(config('zeems.env_path')), InstallState::fromConfig());
    }

    /**
     * @param  array{name: string, url: string, locale: string, timezone: string, mode: string}  $site
     * @param  array{name: string, email: string, password: string}  $admin  The password may be plain or already hashed.
     */
    public function install(DatabaseSettings $database, array $site, array $admin): User
    {
        if ($this->state->isInstalled()) {
            throw new RuntimeException('ZeeMS is already installed.');
        }

        if ($error = $database->test()) {
            throw new RuntimeException($error);
        }

        // 1. Persist the configuration.
        $this->env->set($database->environment() + [
            'APP_NAME' => $site['name'],
            'APP_URL' => rtrim($site['url'], '/'),
            'APP_LOCALE' => $site['locale'],
            'APP_TIMEZONE' => $site['timezone'],
        ]);

        // 2. Use it for the rest of this request, so migrations run against the new database.
        // Timestamps written below must use the site's time zone, like every later request.
        date_default_timezone_set($site['timezone']);

        config([
            'app.timezone' => $site['timezone'],
            'app.name' => $site['name'],
            'app.url' => rtrim($site['url'], '/'),
            "database.connections.{$database->driver}" => $database->connectionConfig(),
            'database.default' => $database->driver,
        ]);
        DB::purge($database->driver);
        DB::setDefaultConnection($database->driver);

        // 3. Create the tables.
        Artisan::call('migrate', ['--force' => true]);

        // 4. Site settings and the first administrator.
        Setting::put([
            'site.name' => $site['name'],
            'site.url' => rtrim($site['url'], '/'),
            'site.locale' => $site['locale'],
            'site.timezone' => $site['timezone'],
            'site.mode' => $site['mode'],
        ]);

        $user = User::create([
            'name' => $admin['name'],
            'email' => $admin['email'],
            'password' => $admin['password'],
            'role' => User::ROLE_ADMIN,
        ]);

        // 5. A first page, so the site is not empty.
        Page::create([
            'title' => trans('installer.sample.title', [], $site['locale']),
            'slug' => trans('installer.sample.slug', [], $site['locale']),
            'blocks' => $this->sampleBlocks($site['locale']),
            'status' => Page::STATUS_PUBLISHED,
            'is_home' => true,
            'author_id' => $user->id,
        ]);

        // 6. Lock the installer.
        $this->state->markInstalled(config('zeems.version'));

        Artisan::call('config:clear');

        return $user;
    }

    /** @return list<array<string, mixed>> */
    private function sampleBlocks(string $locale): array
    {
        $t = fn (string $key) => trans('installer.sample.'.$key, [], $locale);

        return [
            ['id' => 'intro', 'type' => 'text', 'data' => ['markdown' => $t('intro')]],
            ['id' => 'next', 'type' => 'heading', 'data' => ['level' => 2, 'text' => $t('next_heading')]],
            ['id' => 'steps', 'type' => 'text', 'data' => ['markdown' => $t('next')]],
        ];
    }
}
