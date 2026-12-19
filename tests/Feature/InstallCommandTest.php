<?php

namespace Tests\Feature;

use App\Installer\InstallState;
use App\Models\User;
use Tests\TestCase;

class InstallCommandTest extends TestCase
{
    public function test_it_installs_without_questions_when_given_every_option(): void
    {
        $this->artisan('zeems:install', [
            '--db-driver' => 'sqlite',
            '--db-database' => $this->tempDir.'/cli.sqlite',
            '--site-name' => 'CLI Site',
            '--site-url' => 'https://cli.test',
            '--locale' => 'en',
            '--timezone' => 'UTC',
            '--mode' => 'dynamic',
            '--admin-name' => 'Admin',
            '--admin-email' => 'admin@cli.test',
            '--admin-password' => 'a-long-password',
            '--no-interaction' => true,
        ])->assertSuccessful();

        $this->assertTrue(InstallState::fromConfig()->isInstalled());
        $this->assertTrue(User::firstWhere('email', 'admin@cli.test')->isAdmin());
    }

    public function test_it_refuses_to_run_twice(): void
    {
        $this->markInstalled();

        $this->artisan('zeems:install', ['--no-interaction' => true])->assertFailed();
    }

    public function test_it_rejects_invalid_input(): void
    {
        $this->artisan('zeems:install', [
            '--db-driver' => 'sqlite',
            '--db-database' => $this->tempDir.'/cli.sqlite',
            '--site-url' => 'not a url',
            '--admin-email' => 'admin@cli.test',
            '--admin-password' => 'short',
            '--no-interaction' => true,
        ])->assertFailed();

        $this->assertFalse(InstallState::fromConfig()->isInstalled());
    }
}
