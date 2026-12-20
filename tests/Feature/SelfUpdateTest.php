<?php

namespace Tests\Feature;

use App\Auth\Role;
use App\Models\Setting;
use App\Models\User;
use App\Packages\PackageType;
use App\Plugins\PluginManager;
use App\Store\Signature;
use App\Theme\ThemeManager;
use App\Updates\ReleaseFeed;
use App\Updates\UpdateSteps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

class SelfUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const FEED = 'https://updates.test/zeems/releases.json';

    /** @var array{public: string, secret: string} */
    private array $keys;

    /** @var array<string, string> Zip contents by download address. */
    private array $downloads = [];

    /** @var list<array<string, mixed>> */
    private array $releases = [];

    private string $root;

    private FakeUpdateSteps $steps;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Update Zee', 'site.locale' => 'en', 'static.auto_build' => false]);

        $this->keys = Signature::keyPair();
        $this->root = $this->tempDir.'/site';
        $this->installedSite();
        File::ensureDirectoryExists($this->tempDir.'/plugins');

        config([
            'zeems.version' => '0.1.0',
            'zeems.plugins.path' => $this->tempDir.'/plugins',
            'zeems.updates.feed' => self::FEED,
            'zeems.updates.public_keys' => [$this->keys['public']],
            'zeems.updates.method' => 'zip',
            'zeems.updates.root' => $this->root,
            'zeems.updates.cache_path' => $this->tempDir.'/updates.json',
            'zeems.media.path' => $this->root.'/public/media',
        ]);

        $this->steps = new FakeUpdateSteps;
        $this->app->instance(UpdateSteps::class, $this->steps);
        $this->fresh();

        Http::fake(function ($request) {
            if ($request->url() === self::FEED) {
                return Http::response(json_encode(['schema' => 1, 'releases' => $this->releases]));
            }

            return isset($this->downloads[$request->url()]) ? Http::response($this->downloads[$request->url()]) : Http::response('', 404);
        });
    }

    private function fresh(): void
    {
        foreach ([ReleaseFeed::class, PluginManager::class, ThemeManager::class] as $class) {
            $this->app->forgetInstance($class);
        }
    }

    /** A small ZeeMS 0.1.0, with the site's own files next to it. */
    private function installedSite(): void
    {
        $files = [
            'artisan' => '<?php // 0.1.0',
            'app/Old.php' => '<?php // only in 0.1.0',
            'app/Kept.php' => '<?php // 0.1.0',
            'bootstrap/app.php' => '<?php // 0.1.0',
            'config/zeems.php' => "<?php return ['version' => '0.1.0'];",
            'vendor/autoload.php' => '<?php // 0.1.0',
            'public/index.php' => '<?php // 0.1.0',
            'public/zeems/zeems.css' => '/* 0.1.0 */',
            'public/media/photo.jpg' => 'my photo',
            'public/google123.html' => 'site verification',
            'database/migrations/0001_old.php' => '<?php // 0.1.0',
            'database/database.sqlite' => 'my database',
            'database/database.sqlite-wal' => 'my database log',
            'storage/app/note.txt' => 'my note',
            'plugins/mine/plugin.json' => '{}',
            'themes/mine/theme.json' => '{}',
            '.env' => 'APP_KEY=mine',
        ];

        foreach ($files as $name => $contents) {
            File::ensureDirectoryExists(dirname($this->root.'/'.$name));
            file_put_contents($this->root.'/'.$name, $contents);
        }
    }

    /** The files of a release of $version. */
    private function files(string $version, array $extra = []): array
    {
        return [
            'artisan' => "<?php // $version",
            'app/Kept.php' => "<?php // $version",
            'app/New.php' => "<?php // only in $version",
            'bootstrap/app.php' => "<?php // $version",
            'bootstrap/cache/.gitignore' => "*\n!.gitignore\n",
            'config/zeems.php' => "<?php return ['version' => '$version'];",
            'vendor/autoload.php' => "<?php // $version",
            'public/index.php' => "<?php // $version",
            'public/zeems/zeems.css' => "/* $version */",
            'database/migrations/0002_new.php' => "<?php // $version",
            ...$extra,
        ];
    }

    private function zip(array $files, string $folder): string
    {
        $path = $this->tempDir.'/'.uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($folder.$name, $contents);
        }
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /** Put a release in the feed. */
    private function release(string $version, array $entry = [], ?array $files = null, ?string $secret = null): void
    {
        $bytes = $this->zip($files ?? $this->files($version), "zeems-$version/");
        $sha = hash('sha256', $bytes);
        $this->downloads["https://updates.test/zeems/zeems-$version.zip"] = $bytes;

        $this->releases[] = $entry + [
            'version' => $version,
            'released' => '2026-12-01',
            'download' => "zeems-$version.zip",
            'sha256' => $sha,
            'signature' => Signature::sign(Signature::coreMessage($version, $sha), $secret ?? $this->keys['secret']),
            'changelog' => ['en' => "Changes in $version", 'sv' => "Nytt i $version"],
        ];

        @unlink($this->tempDir.'/updates.json');
        $this->fresh();
    }

    private function admin(): User
    {
        return User::factory()->create();
    }

    private function file(string $name): ?string
    {
        return is_file($this->root.'/'.$name) ? file_get_contents($this->root.'/'.$name) : null;
    }

    private function assertStillVersion(string $version): void
    {
        $this->assertSame("<?php return ['version' => '$version'];", $this->file('config/zeems.php'));
        $this->assertSame("<?php // $version", $this->file('vendor/autoload.php'));
        $this->assertSame("<?php // $version", $this->file('public/index.php'));
    }

    private function assertSiteFilesKept(): void
    {
        $this->assertSame('my photo', $this->file('public/media/photo.jpg'));
        $this->assertSame('site verification', $this->file('public/google123.html'));
        $this->assertSame('my note', $this->file('storage/app/note.txt'));
        $this->assertSame('my database', $this->file('database/database.sqlite'));
        $this->assertSame('my database log', $this->file('database/database.sqlite-wal'));
        $this->assertSame('{}', $this->file('plugins/mine/plugin.json'));
        $this->assertSame('{}', $this->file('themes/mine/theme.json'));
        $this->assertSame('APP_KEY=mine', $this->file('.env'));
    }

    public function test_without_a_feed_the_page_explains_how_to_set_it_up(): void
    {
        config(['zeems.updates.feed' => '']);
        $this->fresh();

        $this->actingAs($this->admin())->get('/admin/updates')->assertOk()
            ->assertSee('You have ZeeMS 0.1.0.')
            ->assertSee('No list of releases is set up')
            ->assertSee('ZEEMS_UPDATES_FEED');

        config(['zeems.updates.feed' => 'http://updates.test/releases.json']);
        $this->fresh();
        $this->actingAs($this->admin())->get('/admin/updates')->assertSee('must start with https://');
        Http::assertNothingSent();
    }

    public function test_only_administrators_update_zeems(): void
    {
        $this->release('0.2.0');
        $editor = User::factory()->create(['role' => Role::Editor->value]);

        $this->actingAs($editor)->get('/admin/updates')->assertForbidden();
        $this->actingAs($editor)->post('/admin/updates', ['version' => '0.2.0'])->assertForbidden();
        $this->actingAs($editor)->get('/admin')->assertDontSee('ZeeMS 0.2.0 is available');
        $this->assertStillVersion('0.1.0');
    }

    public function test_a_new_version_is_shown_on_the_dashboard_in_the_menu_and_on_the_page(): void
    {
        $this->release('0.1.1', ['security' => true]);
        $this->release('0.2.0');
        $this->release('0.0.9');
        $admin = $this->admin();

        // The dashboard and the menu read the copy on disk only.
        $this->actingAs($admin)->get('/admin')->assertDontSee('ZeeMS 0.2.0 is available');

        $this->actingAs($admin)->get('/admin/updates')->assertOk()
            ->assertSee('ZeeMS 0.2.0 is available')
            ->assertSee('Changes in 0.2.0')
            ->assertSee('Changes in 0.1.1')
            ->assertDontSee('Changes in 0.0.9')
            ->assertSee('This update fixes a security problem.')
            ->assertSee('Update to 0.2.0');

        $this->actingAs($admin)->get('/admin')
            ->assertSee('ZeeMS 0.2.0 is available, with security fixes.')
            ->assertSee('nav-count-alert', false);

        Setting::put(['site.locale' => 'sv']);
        $this->actingAs($admin)->get('/admin/updates')->assertSee('Nytt i 0.2.0')->assertSee('Uppdatera till 0.2.0');
    }

    public function test_updating_replaces_zeems_and_keeps_the_site(): void
    {
        $this->release('0.2.0');
        $this->steps->onFinish = function (string $root) {
            // The new files are in place while migrations and the check run.
            $this->assertSame('<?php // only in 0.2.0', file_get_contents($root.'/app/New.php'));
        };

        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.2.0'])
            ->assertRedirect('/admin/updates')
            ->assertSessionHas('status', 'ZeeMS was updated from 0.1.0 to 0.2.0.');

        $this->assertStillVersion('0.2.0');
        $this->assertSame('<?php // only in 0.2.0', $this->file('app/New.php'));
        $this->assertNull($this->file('app/Old.php'));
        $this->assertSame('/* 0.2.0 */', $this->file('public/zeems/zeems.css'));
        $this->assertSame('<?php // 0.2.0', $this->file('database/migrations/0002_new.php'));
        $this->assertNull($this->file('database/migrations/0001_old.php'));
        $this->assertDirectoryExists($this->root.'/bootstrap/cache');
        $this->assertSiteFilesKept();

        $this->assertSame(['prepare', 'down', 'finish 0.2.0', 'up'], $this->steps->calls);
        $this->assertSame([], glob($this->root.'/.zeems-update/*', GLOB_ONLYDIR));
    }

    public function test_a_failing_check_puts_the_old_version_back(): void
    {
        $this->release('0.2.0');
        $this->steps->failWith = 'php artisan zeems:check-site: /: Class "Foo" not found';

        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.2.0'])
            ->assertRedirect('/admin/updates')
            ->assertSessionHasErrors(['updates' => 'ZeeMS 0.2.0 could not be installed, so 0.1.0 was put back. Reason: php artisan zeems:check-site: /: Class "Foo" not found']);

        $this->assertStillVersion('0.1.0');
        $this->assertSame('<?php // only in 0.1.0', $this->file('app/Old.php'));
        $this->assertNull($this->file('app/New.php'));
        $this->assertSame('/* 0.1.0 */', $this->file('public/zeems/zeems.css'));
        $this->assertSame('<?php // 0.1.0', $this->file('database/migrations/0001_old.php'));
        $this->assertNull($this->file('database/migrations/0002_new.php'));
        $this->assertSiteFilesKept();
        $this->assertSame(['prepare', 'down', 'finish 0.2.0', 'afterRollback', 'up'], $this->steps->calls);
        $this->assertSame([], glob($this->root.'/.zeems-update/*', GLOB_ONLYDIR));
    }

    public function test_a_site_already_in_maintenance_mode_stays_in_it(): void
    {
        $this->release('0.2.0');
        $this->steps->alreadyDown = true;

        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.2.0'])->assertSessionHas('status');

        $this->assertSame(['prepare', 'down', 'finish 0.2.0'], $this->steps->calls);
    }

    public function test_releases_that_are_not_signed_or_not_zeems_change_nothing(): void
    {
        $other = Signature::keyPair();
        $this->release('0.2.0', secret: $other['secret']);
        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.2.0'])
            ->assertSessionHasErrors(['updates' => 'The release\'s signature is not valid. Nothing was changed.']);

        // A signature for a plugin with the same version and checksum is not one for ZeeMS.
        $this->releases = [];
        $this->release('0.2.0');
        $this->releases[0]['signature'] = Signature::sign(Signature::message(PackageType::Plugin, 'zeems', '0.2.0', $this->releases[0]['sha256']), $this->keys['secret']);
        $this->fresh();
        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.2.0'])
            ->assertSessionHasErrors(['updates' => 'The release\'s signature is not valid. Nothing was changed.']);

        $this->releases = [];
        $this->release('0.2.0', ['sha256' => str_repeat('a', 64)]);
        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.2.0'])
            ->assertSessionHasErrors(['updates' => 'The downloaded file does not match the SHA-256 checksum. Nothing was changed.']);

        $this->releases = [];
        $this->release('0.2.0', files: $this->files('0.3.0'));
        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.2.0'])
            ->assertSessionHasErrors(['updates' => 'The release should be 0.2.0 but says it is 0.3.0.']);

        $this->releases = [];
        $this->release('0.2.0', files: array_diff_key($this->files('0.2.0'), ['vendor/autoload.php' => true]));
        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.2.0'])
            ->assertSessionHasErrors(['updates' => 'The release has no vendor/autoload.php.']);

        $this->releases = [];
        $this->release('0.2.0', files: ['../evil.php' => 'x']);
        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.2.0'])->assertSessionHasErrors('updates');

        $this->assertStillVersion('0.1.0');
        $this->assertFileDoesNotExist($this->tempDir.'/evil.php');
        $this->assertNotContains('down', $this->steps->calls);
    }

    public function test_a_release_with_a_database_file_does_not_replace_the_sites(): void
    {
        $this->release('0.2.0', files: $this->files('0.2.0', ['database/database.sqlite' => 'empty']));

        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.2.0'])->assertSessionHas('status');

        $this->assertStillVersion('0.2.0');
        $this->assertSiteFilesKept();
    }

    public function test_site_data_inside_a_part_that_is_replaced_stops_the_update(): void
    {
        $this->release('0.2.0');
        config(['database.connections.extra' => ['driver' => 'sqlite', 'database' => $this->root.'/app/site.sqlite']]);

        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.2.0'])
            ->assertSessionHasErrors(['updates' => $this->root.'/app/site.sqlite belongs to the site but is inside app, which the update replaces. Move it, then update. Nothing was changed.']);

        $this->assertStillVersion('0.1.0');
        $this->assertNotContains('down', $this->steps->calls);
    }

    public function test_only_the_version_the_administrator_saw_is_installed(): void
    {
        $this->release('0.2.0');

        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.3.0'])
            ->assertSessionHasErrors(['updates' => 'The available version changed. Check the page again.']);
        $this->assertStillVersion('0.1.0');
    }

    public function test_releases_that_do_not_run_here_are_explained(): void
    {
        $this->release('0.3.0', ['requires' => ['php' => '>=99']]);
        $this->release('0.2.0', ['requires' => ['zeems' => '>=0.1']]);
        $this->release('0.2.5', ['requires' => ['zeems' => '>=0.2']]);

        $this->actingAs($this->admin())->get('/admin/updates')
            ->assertSee('ZeeMS 0.3.0 exists but cannot be installed on this server')
            ->assertSee('Update to 0.2.0')
            ->assertDontSee('Update to 0.2.5');
    }

    public function test_plugins_that_do_not_work_with_the_new_version_are_named(): void
    {
        File::ensureDirectoryExists($this->tempDir.'/plugins/old-one');
        file_put_contents($this->tempDir.'/plugins/old-one/plugin.json', json_encode([
            'name' => 'Old one', 'version' => '1.0.0', 'requires' => ['zeems' => '<0.2'],
            'namespace' => 'OldOne\\', 'class' => 'OldOne\\Plugin',
        ]));
        $this->release('0.2.0');

        $this->actingAs($this->admin())->get('/admin/updates')
            ->assertSee('These plugins and themes say they do not work with ZeeMS 0.2.0.')
            ->assertSee('Old one')
            ->assertSee('needs ZeeMS &lt;0.2', false);
    }

    public function test_git_and_composer_installs_are_told_how_to_update(): void
    {
        $this->release('0.2.0');
        config(['zeems.updates.method' => 'auto']);
        File::ensureDirectoryExists($this->root.'/.git');

        $this->actingAs($this->admin())->get('/admin/updates')
            ->assertSee('ZeeMS 0.2.0 is available')
            ->assertSee('git pull')
            ->assertDontSee('Update to 0.2.0')
            ->assertDontSee('Automatic updates');
        $this->actingAs($this->admin())->post('/admin/updates', ['version' => '0.2.0'])
            ->assertSessionHasErrors(['updates' => 'This site is a Git checkout, so it is updated with Git, not from the admin.']);

        config(['zeems.updates.method' => 'composer']);
        $this->actingAs($this->admin())->get('/admin/updates')->assertSee('composer update');

        config(['zeems.updates.method' => 'none']);
        $this->actingAs($this->admin())->get('/admin/updates')->assertSee('turned off');
        $this->actingAs($this->admin())->get('/admin')->assertDontSee('ZeeMS 0.2.0 is available');

        $this->assertStillVersion('0.1.0');
    }

    public function test_the_command_checks_and_updates(): void
    {
        $this->release('0.2.0', ['security' => true]);

        $this->artisan('zeems:self-update', ['--check' => true])
            ->expectsOutputToContain('0.2.0 (security update)')
            ->expectsOutputToContain('Changes in 0.2.0')
            ->assertSuccessful();
        $this->assertStillVersion('0.1.0');

        $this->artisan('zeems:self-update')->expectsOutputToContain('ZeeMS was updated to 0.2.0.')->assertSuccessful();
        $this->assertStillVersion('0.2.0');
    }

    public function test_automatic_updates_install_only_patch_releases_when_turned_on(): void
    {
        $this->release('0.2.0');
        $this->release('0.1.1');
        $this->release('0.1.2', ['requires' => ['php' => '>=99']]);

        $this->artisan('zeems:self-update', ['--auto' => true, '--refresh' => true])
            ->expectsOutputToContain('Automatic updates are turned off.')->assertSuccessful();
        $this->assertStillVersion('0.1.0');

        $this->actingAs($this->admin())->put('/admin/updates/settings', ['auto' => '1'])
            ->assertSessionHas('status', 'Automatic updates were saved.');

        $this->artisan('zeems:self-update', ['--auto' => true])->expectsOutputToContain('ZeeMS was updated to 0.1.1.')->assertSuccessful();
        $this->assertStillVersion('0.1.1');

        // Now 0.1.1 runs: nothing more is automatic, 0.2.0 waits for an administrator.
        config(['zeems.version' => '0.1.1']);
        $this->artisan('zeems:self-update', ['--auto' => true])->expectsOutputToContain('No update can be installed automatically')->assertSuccessful();
        $this->assertStillVersion('0.1.1');
    }

    public function test_a_release_built_with_zeems_release_installs(): void
    {
        $source = $this->tempDir.'/source';
        foreach ($this->files('0.2.0', ['public/media/dev.jpg' => 'not released', 'database/database.sqlite' => 'dev data', 'bootstrap/cache/config.php' => '<?php return [];', '.env' => 'SECRET=1', 'tests/ExampleTest.php' => '<?php']) as $name => $contents) {
            File::ensureDirectoryExists(dirname($source.'/'.$name));
            file_put_contents($source.'/'.$name, $contents);
        }
        file_put_contents($this->tempDir.'/key', $this->keys['secret']);
        $feed = $this->tempDir.'/feed';

        $this->artisan('zeems:release', ['--root' => $source, '--key' => $this->tempDir.'/key', '--out' => $feed, '--feed' => $feed.'/releases.json', '--changelog' => 'New things.', '--security' => true])
            ->assertSuccessful();

        $index = json_decode(file_get_contents($feed.'/releases.json'), true);
        $this->assertSame('0.2.0', $index['releases'][0]['version']);
        $this->assertSame('zeems-0.2.0.zip', $index['releases'][0]['download']);
        $this->assertTrue($index['releases'][0]['security']);

        $zip = new ZipArchive;
        $zip->open($feed.'/zeems-0.2.0.zip');
        $this->assertNotFalse($zip->locateName('zeems-0.2.0/vendor/autoload.php'));
        $this->assertNotFalse($zip->locateName('zeems-0.2.0/bootstrap/cache/.gitignore'));
        $this->assertFalse($zip->locateName('zeems-0.2.0/bootstrap/cache/config.php'));
        $this->assertFalse($zip->locateName('zeems-0.2.0/public/media/dev.jpg'));
        $this->assertFalse($zip->locateName('zeems-0.2.0/.env'));
        $this->assertFalse($zip->locateName('zeems-0.2.0/database/database.sqlite'));
        $this->assertNotFalse($zip->locateName('zeems-0.2.0/database/migrations/0002_new.php'));
        $this->assertFalse($zip->locateName('zeems-0.2.0/tests/ExampleTest.php'));
        $zip->close();

        config(['zeems.updates.feed' => $feed.'/releases.json']);
        $this->fresh();

        $this->artisan('zeems:self-update')->expectsOutputToContain('ZeeMS was updated to 0.2.0.')->assertSuccessful();
        $this->assertStillVersion('0.2.0');
        $this->assertSiteFilesKept();
    }

    public function test_the_site_check_renders_the_site(): void
    {
        $this->artisan('zeems:check-site', ['--expect-version' => '0.1.0'])->expectsOutputToContain('ZeeMS 0.1.0 works.')->assertSuccessful();
        $this->artisan('zeems:check-site', ['--expect-version' => '9.9.9'])->expectsOutputToContain('not 9.9.9')->assertFailed();
    }
}

/** Records the steps instead of running artisan in new processes. */
class FakeUpdateSteps implements UpdateSteps
{
    /** @var list<string> */
    public array $calls = [];

    public ?string $failWith = null;

    public bool $alreadyDown = false;

    /** @var (callable(string): void)|null */
    public $onFinish = null;

    public function prepare(string $root): ?string
    {
        $this->calls[] = 'prepare';

        return null;
    }

    public function down(): bool
    {
        $this->calls[] = 'down';

        return ! $this->alreadyDown;
    }

    public function up(): void
    {
        $this->calls[] = 'up';
    }

    public function finish(string $root, string $version, bool $recache): ?string
    {
        $this->calls[] = "finish $version";

        if ($this->onFinish) {
            ($this->onFinish)($root);
        }

        return $this->failWith;
    }

    public function afterRollback(string $root, bool $recache): void
    {
        $this->calls[] = 'afterRollback';
    }
}
