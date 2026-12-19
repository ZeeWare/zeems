<?php

namespace Tests\Feature;

use App\Installer\InstallState;
use App\Models\Setting;
use App\Models\User;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    public function test_every_page_redirects_to_the_installer_until_installed(): void
    {
        $this->get('/')->assertRedirect(route('install.welcome'));
        $this->get('/admin')->assertRedirect(route('install.welcome'));
        $this->get('/install')->assertOk()->assertSee('ZeeMS');
    }

    public function test_the_installer_is_locked_once_installed(): void
    {
        $this->markInstalled();

        $this->get('/install')->assertNotFound();
        $this->post('/install/review')->assertNotFound();
    }

    public function test_steps_cannot_be_skipped(): void
    {
        $this->get('/install/admin')->assertRedirect(route('install.welcome'));

        $this->withSession(['install.locale' => 'en', 'install.requirements' => true])
            ->get('/install/review')
            ->assertRedirect(route('install.database'));
    }

    public function test_the_installer_speaks_swedish(): void
    {
        $this->post('/install', ['locale' => 'sv'])->assertRedirect(route('install.requirements'));

        $this->get('/install/requirements')->assertSee('Systemkrav');
    }

    public function test_the_database_step_reports_connection_errors(): void
    {
        $this->withSession(['install.locale' => 'en', 'install.requirements' => true])
            ->from('/install/database')
            ->post('/install/database', [
                'driver' => 'mysql',
                'host' => '127.0.0.1',
                'port' => 1,
                'database' => 'zeems',
                'username' => 'nobody',
                'password' => 'secret',
            ])
            ->assertRedirect('/install/database')
            ->assertSessionHasErrors('connection')
            ->assertSessionMissing('install.database');
    }

    public function test_a_complete_installation_with_sqlite(): void
    {
        $database = $this->tempDir.'/site.sqlite';

        $this->post('/install', ['locale' => 'sv'])->assertRedirect(route('install.requirements'));
        $this->get('/install/requirements')->assertOk();
        $this->post('/install/requirements')->assertRedirect(route('install.database'));
        $this->get('/install/database')->assertOk();
        $this->post('/install/database', ['driver' => 'sqlite', 'database' => $database, 'prefix' => 'zee_'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('install.site'));
        $this->get('/install/site')->assertOk()->assertSee('Europe/Stockholm');
        $this->post('/install/site', [
            'name' => 'Min sajt',
            'url' => 'https://example.test/',
            'locale' => 'sv',
            'timezone' => 'Europe/Stockholm',
            'mode' => 'static',
        ])->assertRedirect(route('install.admin'));
        $this->get('/install/admin')->assertOk();
        $this->post('/install/admin', [
            'name' => 'Åsa Admin',
            'email' => 'asa@example.test',
            'password' => 'correct horse battery',
            'password_confirmation' => 'correct horse battery',
        ])->assertRedirect(route('install.review'));
        $this->get('/install/review')->assertOk()->assertSee('Min sajt')->assertSee('asa@example.test');

        $this->post('/install/review')
            ->assertOk()
            ->assertSee('ZeeMS är installerat');

        // Locked, configured and signed in.
        $this->assertTrue(InstallState::fromConfig()->isInstalled());
        $env = Dotenv::parse(file_get_contents($this->tempDir.'/.env'));
        $this->assertSame('sqlite', $env['DB_CONNECTION']);
        $this->assertSame($database, $env['DB_DATABASE']);
        $this->assertSame('zee_', $env['DB_PREFIX']);
        $this->assertSame('Min sajt', $env['APP_NAME']);
        $this->assertSame('https://example.test', $env['APP_URL']);
        $this->assertSame('Europe/Stockholm', $env['APP_TIMEZONE']);

        $user = User::firstWhere('email', 'asa@example.test');
        $this->assertTrue($user->isAdmin());
        $this->assertTrue(Hash::check('correct horse battery', $user->password));
        $this->assertSame('static', Setting::get('site.mode'));
        $this->assertSame('Europe/Stockholm', date_default_timezone_get());
        $this->assertAuthenticatedAs($user);

        $this->get('/admin')->assertOk()->assertSee('Välkommen, Åsa Admin!');
        $this->get('/install')->assertNotFound();
    }

    public function test_the_admin_password_must_be_confirmed_and_long_enough(): void
    {
        $this->withSession(['install.locale' => 'en', 'install.requirements' => true, 'install.database' => [], 'install.site' => []])
            ->post('/install/admin', [
                'name' => 'A',
                'email' => 'not-an-email',
                'password' => 'short',
                'password_confirmation' => 'other',
            ])
            ->assertSessionHasErrors(['email', 'password']);
    }
}
