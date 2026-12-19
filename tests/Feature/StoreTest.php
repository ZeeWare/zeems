<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Packages\PackageType;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Store\HealthCheck;
use App\Store\Registry;
use App\Store\Signature;
use App\Theme\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    private const REGISTRY = 'https://registry.test/v1/index.json';

    /** @var array{public: string, secret: string} */
    private array $keys;

    /** @var array<string, string> Zip contents by download address. */
    private array $downloads = [];

    /** @var list<array<string, mixed>> */
    private array $packages = [];

    private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Store Zee', 'site.locale' => 'en', 'static.auto_build' => false]);

        File::ensureDirectoryExists($this->tempDir.'/plugins');
        File::copyDirectory(base_path('themes'), $this->tempDir.'/themes');
        $this->keys = Signature::keyPair();

        config([
            'zeems.plugins.path' => $this->tempDir.'/plugins',
            'zeems.themes.path' => $this->tempDir.'/themes',
            'zeems.store.registry' => self::REGISTRY,
            'zeems.store.public_keys' => [$this->keys['public']],
            'zeems.store.cache_path' => $this->tempDir.'/registry.json',
            'zeems.store.health_check' => false,
        ]);
        $this->fresh();

        Http::fake(function ($request) {
            if ($this->down) {
                return Http::response('down', 503);
            }

            if ($request->url() === self::REGISTRY) {
                return Http::response(json_encode([
                    'schema' => 1,
                    'categories' => ['seo' => ['en' => 'Search engines', 'sv' => 'Sökmotorer'], 'design' => 'Design'],
                    'packages' => $this->packages,
                ]));
            }

            return isset($this->downloads[$request->url()]) ? Http::response($this->downloads[$request->url()]) : Http::response('', 404);
        });
    }

    private function fresh(): void
    {
        foreach ([Hooks::class, PluginManager::class, ThemeManager::class, Registry::class] as $class) {
            $this->app->forgetInstance($class);
        }
    }

    private function zip(array $files): string
    {
        $path = $this->tempDir.'/'.uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
            $zip->setMtimeName($name, 315532800);
        }
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /** A plugin release: its files, and its entry in the registry. */
    private function pluginRelease(string $slug, string $version, array $files = [], array $release = [], ?string $secret = null): array
    {
        $bytes = $this->zip([
            "$slug/plugin.json" => json_encode(['name' => ucfirst($slug), 'version' => $version, 'namespace' => 'Store'.ucfirst($slug).'\\', 'class' => 'Store'.ucfirst($slug).'\\Plugin']),
            "$slug/src/Plugin.php" => '<?php namespace Store'.ucfirst($slug).'; class Plugin extends \App\Plugins\Plugin {}',
            ...$files,
        ]);

        return $this->release(PackageType::Plugin, $slug, $version, $bytes, $release, $secret);
    }

    private function themeRelease(string $slug, string $version, array $release = []): array
    {
        $bytes = $this->zip([
            "$slug/theme.json" => json_encode(['name' => ucfirst($slug), 'version' => $version]),
            "$slug/templates/home.blade.php" => "@extends('theme::layout')\n@section('content')<p>".ucfirst($slug)." $version</p>@endsection",
        ]);

        return $this->release(PackageType::Theme, $slug, $version, $bytes, $release);
    }

    private function release(PackageType $type, string $slug, string $version, string $bytes, array $release, ?string $secret = null): array
    {
        $sha = hash('sha256', $bytes);
        $address = "packages/$slug-$version.zip";
        $this->downloads['https://registry.test/v1/'.$address] = $bytes;

        return $release + [
            'version' => $version,
            'requires' => ['zeems' => '>=0.1'],
            'download' => $address,
            'sha256' => $sha,
            'signature' => Signature::sign(Signature::message($type, $slug, $version, $sha), $secret ?? $this->keys['secret']),
            'changelog' => ['en' => "Changes in $version", 'sv' => "Nytt i $version"],
            'released' => '2026-12-01',
        ];
    }

    private function publish(string $type, string $slug, array $releases, array $extra = []): void
    {
        $this->packages = array_values(array_filter($this->packages, fn ($p) => $p['slug'] !== $slug));
        $this->packages[] = $extra + [
            'type' => $type, 'slug' => $slug, 'name' => ucfirst($slug),
            'description' => ['en' => "The $slug $type.", 'sv' => "Det svenska $slug."],
            'author' => 'Zee', 'categories' => ['seo'], 'verified' => true,
            'releases' => $releases,
        ];
        @unlink($this->tempDir.'/registry.json');
        $this->fresh();
    }

    private function admin(): User
    {
        return User::factory()->create();
    }

    public function test_without_a_registry_the_store_explains_how_to_set_it_up(): void
    {
        config(['zeems.store.registry' => '']);
        $this->fresh();

        $this->actingAs($this->admin())->get('/admin/store')->assertOk()
            ->assertSee('No registry is set up for the store.')
            ->assertSee('ZEEMS_STORE_REGISTRY');
        $this->actingAs($this->admin())->get('/admin/plugins')->assertDontSee('More plugins in the store');

        config(['zeems.store.registry' => self::REGISTRY, 'zeems.store.public_keys' => []]);
        $this->fresh();
        $this->actingAs($this->admin())->get('/admin/store')->assertSee('The store has no public key');

        config(['zeems.store.registry' => 'http://registry.test/index.json', 'zeems.store.public_keys' => [$this->keys['public']]]);
        $this->fresh();
        $this->actingAs($this->admin())->get('/admin/store')->assertSee('must start with https://');
        Http::assertNothingSent();
    }

    public function test_browsing_searching_and_filtering_the_store(): void
    {
        $this->publish('plugin', 'sitemap-plus', [$this->pluginRelease('sitemap-plus', '1.0.0')], ['icon' => 'icons/sitemap.png']);
        $this->publish('plugin', 'gallery', [$this->pluginRelease('gallery', '2.0.0')], ['categories' => ['design'], 'verified' => false]);
        $this->publish('plugin', 'future', [$this->pluginRelease('future', '1.0.0', release: ['requires' => ['zeems' => '>=99']])]);
        $this->publish('theme', 'calm', [$this->themeRelease('calm', '1.0.0')]);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/store')->assertOk()
            ->assertSee('Sitemap-plus')
            ->assertSee('https://registry.test/v1/icons/sitemap.png')
            ->assertSee('Gallery')
            ->assertSee('Verified')
            ->assertSee('Install 1.0.0')
            ->assertSee('Requires ZeeMS &gt;=99', false)
            ->assertSee('Search engines')
            ->assertDontSee('Calm');

        $this->actingAs($admin)->get('/admin/store?q=gall')->assertSee('Gallery')->assertDontSee('Sitemap-plus');
        $this->actingAs($admin)->get('/admin/store?category=design')->assertSee('Gallery')->assertDontSee('Sitemap-plus');
        $this->actingAs($admin)->get('/admin/store?q=nothing-like-this')->assertSee('Nothing matches your search.');
        $this->actingAs($admin)->get('/admin/store?type=theme')->assertSee('Calm')->assertDontSee('Gallery');

        $this->actingAs($admin)->get('/admin/store/plugin/gallery')->assertOk()
            ->assertSee('Changes in 2.0.0')
            ->assertSee('Not reviewed by the registry');
        $this->actingAs($admin)->get('/admin/store/plugin/nope')->assertNotFound();

        app()->setLocale('sv');
        Setting::put(['site.locale' => 'sv']);
        $this->actingAs($admin)->get('/admin/store')->assertSee('Det svenska gallery.')->assertSee('Sökmotorer');

        // The registry is fetched once, and kept on disk.
        Http::assertSentCount(1);
    }

    public function test_only_users_who_manage_plugins_or_themes_use_the_store(): void
    {
        $this->publish('plugin', 'gallery', [$this->pluginRelease('gallery', '1.0.0')]);
        $editor = User::factory()->editor()->create();

        $this->actingAs($editor)->get('/admin/store')->assertForbidden();
        $this->actingAs($editor)->post('/admin/store/plugin/gallery')->assertForbidden();
        $this->actingAs($editor)->get('/admin')->assertDontSee(url('/admin/store'));
        $this->assertDirectoryDoesNotExist($this->tempDir.'/plugins/gallery');
    }

    public function test_installing_a_plugin_and_a_theme_from_the_store(): void
    {
        $this->publish('plugin', 'gallery', [$this->pluginRelease('gallery', '1.1.0'), $this->pluginRelease('gallery', '1.0.0')]);
        $this->publish('theme', 'calm', [$this->themeRelease('calm', '1.0.0')]);
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/store/plugin/gallery')
            ->assertRedirect(route('admin.plugins.index'))
            ->assertSessionHas('status', 'Gallery 1.1.0 was installed. Enable it when you are ready.');
        $this->assertStringContainsString('"1.1.0"', file_get_contents($this->tempDir.'/plugins/gallery/plugin.json'));

        $this->actingAs($admin)->post('/admin/store/theme/calm')->assertRedirect(route('admin.themes.index'));
        $this->assertFileExists($this->tempDir.'/themes/calm/templates/home.blade.php');

        $this->fresh();
        $this->actingAs($admin)->get('/admin/store')->assertSee('Installed (1.1.0)');
        $this->actingAs($admin)->post('/admin/store/plugin/gallery')->assertSessionHasErrors('store');
    }

    public function test_the_newest_release_that_runs_here_is_installed(): void
    {
        $this->publish('plugin', 'gallery', [
            $this->pluginRelease('gallery', '2.0.0', release: ['requires' => ['php' => '>=99']]),
            $this->pluginRelease('gallery', '1.5.0'),
        ]);

        $this->actingAs($this->admin())->post('/admin/store/plugin/gallery')->assertSessionHasNoErrors();
        $this->assertStringContainsString('"1.5.0"', file_get_contents($this->tempDir.'/plugins/gallery/plugin.json'));
    }

    public function test_releases_that_do_not_match_their_checksum_or_signature_are_refused(): void
    {
        $admin = $this->admin();
        $other = Signature::keyPair();
        $good = $this->pluginRelease('gallery', '1.0.0');

        $cases = [
            'checksum' => ['sha256' => str_repeat('a', 64)] + $good,
            'signature' => $this->pluginRelease('gallery', '1.0.0', secret: $other['secret']),
            // A valid signature for another version cannot be reused.
            'signature ' => ['signature' => $this->pluginRelease('gallery', '0.9.0')['signature']] + $good,
        ];

        foreach ($cases as $expected => $release) {
            $this->publish('plugin', 'gallery', [$release]);
            $this->actingAs($admin)->post('/admin/store/plugin/gallery')->assertSessionHasErrors('store');
            $this->assertStringContainsString(trim($expected) === 'checksum' ? 'SHA-256' : 'signature', session('errors')->first('store'));
            $this->assertDirectoryDoesNotExist($this->tempDir.'/plugins/gallery');
        }

        // A zip holding another plugin than the registry says.
        $this->publish('plugin', 'gallery', [$this->release(PackageType::Plugin, 'gallery', '1.0.0', $this->zip(['evil/plugin.json' => json_encode(['name' => 'Evil', 'version' => '1.0.0'])]), [])]);
        $this->actingAs($admin)->post('/admin/store/plugin/gallery')->assertSessionHasErrors('store');
        $this->assertSame('The zip file holds evil, not gallery.', session('errors')->first('store'));
        $this->assertSame([], array_diff(scandir($this->tempDir.'/plugins'), ['.', '..']));
    }

    public function test_a_second_public_key_lets_a_registry_move_to_a_new_key(): void
    {
        $new = Signature::keyPair();
        config(['zeems.store.public_keys' => [$this->keys['public'], $new['public']]]);
        $this->publish('plugin', 'gallery', [$this->pluginRelease('gallery', '1.0.0', secret: $new['secret'])]);

        $this->actingAs($this->admin())->post('/admin/store/plugin/gallery')->assertSessionHasNoErrors();
        $this->assertDirectoryExists($this->tempDir.'/plugins/gallery');
    }

    public function test_updates_are_listed_and_installed_with_their_migrations(): void
    {
        $admin = $this->admin();
        $migration = '<?php use Illuminate\Database\Migrations\Migration; use Illuminate\Database\Schema\Blueprint; use Illuminate\Support\Facades\Schema;
            return new class extends Migration { public function up(): void { Schema::create("gallery_items", fn (Blueprint $t) => $t->id()); } public function down(): void { Schema::dropIfExists("gallery_items"); } };';

        $this->publish('plugin', 'gallery', [$this->pluginRelease('gallery', '1.0.0')]);
        $this->publish('theme', 'calm', [$this->themeRelease('calm', '1.0.0')]);
        $this->actingAs($admin)->post('/admin/store/plugin/gallery');
        $this->actingAs($admin)->post('/admin/store/theme/calm');
        $this->actingAs($admin)->post('/admin/plugins/gallery/enable')->assertSessionHasNoErrors();

        $this->actingAs($admin)->get('/admin/store/updates')->assertSee('All plugins and themes are up to date.');

        $this->publish('plugin', 'gallery', [
            $this->pluginRelease('gallery', '1.2.0', ['gallery/database/migrations/2026_01_01_000000_create_gallery_items.php' => $migration]),
            $this->pluginRelease('gallery', '1.1.0'),
            $this->pluginRelease('gallery', '1.0.0'),
        ]);
        $this->publish('theme', 'calm', [$this->themeRelease('calm', '1.1.0'), $this->themeRelease('calm', '1.0.0')]);
        $this->actingAs($admin)->get('/admin/store/updates');

        // The menu counts updates from the copy on disk.
        $this->actingAs($admin)->get('/admin')->assertSee('<span class="nav-count"', false)->assertSee('2 updates are available.');
        $this->actingAs($admin)->get('/admin/store/updates')
            ->assertSee('Changes in 1.2.0')
            ->assertSee('Changes in 1.1.0')
            ->assertDontSee('Changes in 1.0.0')
            ->assertSee('Update all');

        $this->actingAs($admin)->post('/admin/store/updates', ['package' => 'plugin:gallery'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Gallery was updated from 1.0.0 to 1.2.0.');
        $this->assertTrue(Schema::hasTable('gallery_items'));
        $this->fresh();
        $this->assertTrue(app(PluginManager::class)->isEnabled('gallery'));
        $this->assertSame('1.2.0', app(PluginManager::class)->find('gallery')->version());

        $this->actingAs($admin)->post('/admin/store/updates', ['all' => 1])->assertSessionHas('status', 'Calm was updated from 1.0.0 to 1.1.0.');
        $this->assertSame([], glob($this->tempDir.'/*/.backup-*'));
        $this->actingAs($admin)->post('/admin/store/updates', ['package' => 'plugin:gallery'])->assertNotFound();
    }

    public function test_a_failed_update_puts_the_previous_version_back(): void
    {
        $admin = $this->admin();
        $this->publish('plugin', 'gallery', [$this->pluginRelease('gallery', '1.0.0', ['gallery/README.md' => 'one'])]);
        $this->actingAs($admin)->post('/admin/store/plugin/gallery');
        $this->actingAs($admin)->post('/admin/plugins/gallery/enable');

        // The new version does not load.
        $this->publish('plugin', 'gallery', [$this->pluginRelease('gallery', '1.1.0', ['gallery/README.md' => 'two'])]);
        $this->app->instance(HealthCheck::class, new class extends HealthCheck
        {
            public function check(PackageType $type, string $slug): ?string
            {
                return 'Class "StoreGallery\Missing" not found';
            }
        });

        $this->actingAs($admin)->post('/admin/store/updates', ['package' => 'plugin:gallery'])->assertSessionHasErrors('store');
        $this->assertSame(
            'Gallery 1.1.0 could not be installed, so 1.0.0 was put back. Reason: it does not load: Class "StoreGallery\Missing" not found',
            session('errors')->first('store'),
        );
        $this->assertSame('one', file_get_contents($this->tempDir.'/plugins/gallery/README.md'));
        $this->assertStringContainsString('"1.0.0"', file_get_contents($this->tempDir.'/plugins/gallery/plugin.json'));
        $this->assertSame([], glob($this->tempDir.'/plugins/.backup-*'));
        $this->fresh();
        $this->assertTrue(app(PluginManager::class)->isEnabled('gallery'));

        // A migration that fails rolls back too.
        $this->app->forgetInstance(HealthCheck::class);
        $this->publish('plugin', 'gallery', [$this->pluginRelease('gallery', '1.2.0', [
            'gallery/database/migrations/2026_01_01_000000_boom.php' => '<?php return new class extends Illuminate\Database\Migrations\Migration { public function up(): void { throw new RuntimeException("Boom"); } };',
        ])]);
        $this->actingAs($admin)->post('/admin/store/updates', ['package' => 'plugin:gallery'])->assertSessionHasErrors('store');
        $this->assertStringContainsString('Boom', session('errors')->first('store'));
        $this->assertStringContainsString('"1.0.0"', file_get_contents($this->tempDir.'/plugins/gallery/plugin.json'));
    }

    public function test_the_health_check_loads_the_package_in_a_new_process(): void
    {
        config(['zeems.store.health_check' => true]);
        $check = app(HealthCheck::class);

        File::ensureDirectoryExists($this->tempDir.'/plugins/broken/src');
        file_put_contents($this->tempDir.'/plugins/broken/plugin.json', json_encode(['name' => 'Broken', 'version' => '1.0.0', 'namespace' => 'Broken\\', 'class' => 'Broken\\Plugin']));
        file_put_contents($this->tempDir.'/plugins/broken/src/Plugin.php', '<?php namespace Broken; class Plugin extends \App\Plugins\Plugin { public function boot(\App\Plugins\PluginApi $zee): void { throw new \RuntimeException("Broken at boot"); } }');
        File::ensureDirectoryExists($this->tempDir.'/themes/bad/templates');
        file_put_contents($this->tempDir.'/themes/bad/theme.json', json_encode(['name' => 'Bad', 'version' => '1.0.0']));
        file_put_contents($this->tempDir.'/themes/bad/templates/home.blade.php', '@if (true) <p>never closed</p> <?php if (');

        $this->assertNull($check->check(PackageType::Theme, 'zee-starter'));
        $this->assertStringContainsString('Broken at boot', (string) $check->check(PackageType::Plugin, 'broken'));
        $this->assertStringContainsString('home.blade.php', (string) $check->check(PackageType::Theme, 'bad'));
    }

    public function test_an_old_copy_of_the_registry_is_used_when_it_cannot_be_fetched(): void
    {
        $this->publish('plugin', 'gallery', [$this->pluginRelease('gallery', '1.0.0')]);
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/store')->assertSee('Gallery');

        $this->travel(2)->days();
        $this->down = true;
        $this->fresh();

        $this->actingAs($admin)->get('/admin/store')->assertSee('Gallery')->assertSee('HTTP 503');
        $this->actingAs($admin)->post('/admin/store/refresh')->assertSessionHasErrors('store');
    }

    public function test_a_registry_on_the_server_built_with_the_package_command(): void
    {
        $registry = $this->tempDir.'/registry';
        $source = $this->tempDir.'/source/hello';
        File::ensureDirectoryExists($source.'/src');
        File::ensureDirectoryExists($source.'/node_modules/x');
        file_put_contents($source.'/plugin.json', json_encode(['name' => 'Hello', 'version' => '1.0.0', 'description' => 'Says hello.']));
        file_put_contents($source.'/src/Plugin.php', '<?php');
        file_put_contents($source.'/node_modules/x/index.js', 'x');
        file_put_contents($this->tempDir.'/key', $this->keys['secret']);

        $this->artisan('zeems:package', [
            'path' => $source, '--key' => $this->tempDir.'/key', '--out' => $registry.'/packages',
            '--registry' => $registry.'/index.json', '--changelog' => 'First release',
        ])->assertSuccessful();

        $zip = new ZipArchive;
        $zip->open($registry.'/packages/hello-1.0.0.zip');
        $this->assertNotFalse($zip->locateName('hello/plugin.json'));
        $this->assertFalse($zip->locateName('hello/node_modules/x/index.js'));
        $zip->close();

        $index = json_decode(file_get_contents($registry.'/index.json'), true);
        $this->assertSame('packages/hello-1.0.0.zip', $index['packages'][0]['releases'][0]['download']);
        $this->assertSame('First release', $index['packages'][0]['releases'][0]['changelog']);

        config(['zeems.store.registry' => $registry.'/index.json']);
        $this->fresh();
        $this->actingAs($this->admin())->post('/admin/store/plugin/hello')->assertSessionHasNoErrors();
        $this->assertFileExists($this->tempDir.'/plugins/hello/src/Plugin.php');

        // A new version is added next to the old one.
        file_put_contents($source.'/plugin.json', json_encode(['name' => 'Hello', 'version' => '1.1.0']));
        $this->artisan('zeems:package', ['path' => $source, '--key' => $this->tempDir.'/key', '--out' => $registry.'/packages', '--registry' => $registry.'/index.json'])->assertSuccessful();
        $this->fresh();

        $this->artisan('zeems:updates')->expectsOutputToContain('plugin:hello')->assertSuccessful();
        $this->artisan('zeems:updates', ['--install' => true])->assertSuccessful();
        $this->assertStringContainsString('"1.1.0"', file_get_contents($this->tempDir.'/plugins/hello/plugin.json'));
        $this->fresh();
        $this->artisan('zeems:updates')->expectsOutputToContain('Everything is up to date.')->assertSuccessful();
    }

    public function test_the_package_command_refuses_unsigned_registry_entries_and_creates_keys(): void
    {
        $source = $this->tempDir.'/source/calm';
        File::ensureDirectoryExists($source.'/templates');
        file_put_contents($source.'/theme.json', json_encode(['name' => 'Calm', 'version' => '1.0.0']));

        $this->artisan('zeems:package', ['path' => $source, '--out' => $this->tempDir.'/dist'])->assertSuccessful();
        $this->assertFileExists($this->tempDir.'/dist/calm-1.0.0.zip');
        $this->artisan('zeems:package', ['path' => $source, '--out' => $this->tempDir.'/dist', '--registry' => $this->tempDir.'/index.json'])->assertFailed();
        $this->artisan('zeems:package', ['path' => $this->tempDir.'/source'])->assertFailed();

        $this->artisan('zeems:package:keygen', ['--out' => $this->tempDir.'/new.key'])->expectsOutputToContain('Public key')->assertSuccessful();
        $this->assertSame(88, strlen(trim(file_get_contents($this->tempDir.'/new.key'))));
        $this->artisan('zeems:package:keygen', ['--out' => $this->tempDir.'/new.key'])->assertFailed();
    }
}
