<?php

namespace Tests\Feature;

use App\Blocks\BlockRegistry;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginException;
use App\Plugins\PluginManager;
use App\Plugins\PluginManifest;
use App\Static\StaticSiteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

class PluginsTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Plugin Zee', 'site.locale' => 'en', 'static.auto_build' => false]);

        // A fresh plugins folder with copies of the bundled plugins.
        $this->dir = sys_get_temp_dir().'/zeems-plugins-'.uniqid();
        File::copyDirectory(base_path('plugins'), $this->dir);
        config(['zeems.plugins.path' => $this->dir]);
        $this->freshManager();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function freshManager(): PluginManager
    {
        $this->app->forgetInstance(Hooks::class);
        $this->app->forgetInstance(PluginManager::class);

        return app(PluginManager::class);
    }

    /**
     * Boot the enabled plugins as a new request would: plugin routes before
     * the catch-all page route.
     */
    private function bootPlugins(): PluginManager
    {
        $manager = $this->freshManager();
        $manager->bootAll();

        $router = app('router');
        $sorted = new RouteCollection;
        $last = [];
        foreach ($router->getRoutes()->getRoutes() as $route) {
            in_array($route->getName(), ['page', 'home'], true) ? $last[] = $route : $sorted->add($route);
        }
        foreach ($last as $route) {
            $sorted->add($route);
        }
        $router->setRoutes($sorted);

        return $manager;
    }

    private function plugin(string $slug, array $manifest, array $files = []): void
    {
        File::ensureDirectoryExists($this->dir.'/'.$slug);
        file_put_contents($this->dir.'/'.$slug.'/plugin.json', json_encode($manifest));
        foreach ($files as $path => $contents) {
            File::ensureDirectoryExists(dirname($this->dir.'/'.$slug.'/'.$path));
            file_put_contents($this->dir.'/'.$slug.'/'.$path, $contents);
        }
    }

    private function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zeems-zip').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        return $path;
    }

    public function test_the_bundled_plugins_are_found_and_valid(): void
    {
        $all = app(PluginManager::class)->all();

        foreach (['callout', 'not-found-log', 'site-verification'] as $slug) {
            $this->assertInstanceOf(PluginManifest::class, $all[$slug], $slug);
            $this->assertNull($all[$slug]->incompatibility());
        }

        $this->assertSame('Site verification', $all['site-verification']->name());
        app()->setLocale('sv');
        $this->assertSame('Webbplatsverifiering', $all['site-verification']->name());
    }

    public function test_broken_manifests_are_listed_with_a_reason(): void
    {
        $this->plugin('no-version', ['name' => 'X']);
        $this->plugin('Bad_Name', ['name' => 'X', 'version' => '1.0.0']);
        File::ensureDirectoryExists($this->dir.'/bad-json');
        file_put_contents($this->dir.'/bad-json/plugin.json', '{nope');
        $this->plugin('too-new', ['name' => 'X', 'version' => '1.0.0', 'requires' => ['zeems' => '>=9.0']]);

        $all = $this->freshManager()->all();

        $this->assertInstanceOf(PluginException::class, $all['no-version']);
        $this->assertStringContainsString('has no version', $all['no-version']->getMessage());
        $this->assertInstanceOf(PluginException::class, $all['Bad_Name']);
        $this->assertStringContainsString('cannot be read', $all['bad-json']->getMessage());
        $this->assertSame('Requires ZeeMS >=9.0 (installed: 0.1.0-dev).', $all['too-new']->incompatibility());

        $this->actingAs(User::factory()->create())->get('/admin/plugins')
            ->assertOk()
            ->assertSee('Cannot be read')
            ->assertSee('Requires ZeeMS &gt;=9.0', false);

        $this->actingAs(User::factory()->create())->post('/admin/plugins/too-new/enable')
            ->assertSessionHasErrors('plugin');
        $this->assertSame([], app(PluginManager::class)->enabled());
    }

    public function test_only_administrators_manage_plugins(): void
    {
        $this->actingAs(User::factory()->editor()->create())->get('/admin/plugins')->assertForbidden();
        $this->actingAs(User::factory()->editor()->create())->post('/admin/plugins/callout/enable')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/plugins')->assertOk()->assertSee('Callout block');
    }

    public function test_site_verification_adds_meta_tags_from_its_settings(): void
    {
        $admin = User::factory()->create();
        Page::factory()->create(['slug' => 'start', 'is_home' => true]);

        $this->actingAs($admin)->post('/admin/plugins/site-verification/enable')->assertSessionHasNoErrors();
        $this->assertSame(['site-verification'], app(PluginManager::class)->enabled());

        $this->actingAs($admin)->put('/admin/plugins/site-verification/settings', [
            'google' => '<meta name="google-site-verification" content="abc123XYZ" />',
            'bing' => 'BING42',
        ])->assertSessionHasNoErrors();

        $this->bootPlugins();
        auth()->logout();
        $this->get('/')
            ->assertSee('<meta name="google-site-verification" content="abc123XYZ">', false)
            ->assertSee('<meta name="msvalidate.01" content="BING42">', false)
            ->assertDontSee('yandex-verification', false);
    }

    public function test_the_callout_block_works_in_the_editor_the_site_and_static_builds(): void
    {
        app(PluginManager::class)->enable('callout');
        $this->bootPlugins();

        $this->assertNotNull(app(BlockRegistry::class)->get('callout'));

        Page::factory()->create(['slug' => 'start', 'is_home' => true, 'blocks' => [
            ['id' => 'c', 'type' => 'callout', 'data' => ['tone' => 'warning', 'title' => 'Obs', 'markdown' => 'Closed **Monday**.']],
        ]]);

        $this->actingAs(User::factory()->create())->get('/admin/pages/create')->assertSee('"type":"callout"', false);
        auth()->logout();

        $this->get('/')
            ->assertSee('<aside class="zeems-callout zeems-callout-warning" role="note">', false)
            ->assertSee('<strong>Monday</strong>', false)
            ->assertSee('/plugins/callout/callout.css?v=1.0.0', false);
        $this->get('/plugins/callout/callout.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
        $this->get('/plugins/callout/../plugin.json')->assertNotFound();

        Setting::put(['site.mode' => 'static', 'site.url' => 'https://www.example.com']);
        app(StaticSiteBuilder::class)->build();
        $out = config('zeems.static.path');
        $this->assertFileExists($out.'/plugins/callout/callout.css');
        $this->assertStringContainsString('zeems-callout-warning', file_get_contents($out.'/index.html'));
    }

    public function test_assets_of_disabled_plugins_are_not_served(): void
    {
        $this->bootPlugins();
        $this->get('/plugins/callout/callout.css')->assertNotFound();
    }

    public function test_the_404_log_records_and_turns_misses_into_redirects(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post('/admin/plugins/not-found-log/enable')->assertSessionHasNoErrors();
        $this->assertTrue(Schema::hasTable('plugin_not_found_log'));

        $this->bootPlugins();
        auth()->logout();

        $this->get('/old-menu', ['Referer' => 'https://example.org/link'])->assertNotFound();
        $this->get('/old-menu')->assertNotFound();
        $this->get('/wp-login.php')->assertNotFound();
        $this->get('/.env')->assertNotFound();

        $row = DB::table('plugin_not_found_log')->first();
        $this->assertSame('/old-menu', $row->path);
        $this->assertSame(2, (int) $row->hits);
        $this->assertSame('https://example.org/link', $row->referrer);
        $this->assertSame(1, DB::table('plugin_not_found_log')->count());

        $this->actingAs($admin)->get('/admin')->assertSee('Missing addresses (7 days)')->assertSee('/old-menu');
        $this->actingAs($admin)->get('/admin/plugin/not-found-log')->assertOk()->assertSee('/old-menu')->assertSee('example.org');
        $this->actingAs($admin)->get('/admin/plugins')->assertSee('href="'.url('/admin/plugin/not-found-log').'"', false);

        $this->actingAs($admin)->post('/admin/plugin/not-found-log/redirect', ['from_path' => '/old-menu', 'to_path' => '/menu'])
            ->assertRedirect('/admin/plugin/not-found-log');
        $this->assertSame('/menu', Redirect::findFor('/old-menu')->to_path);
        $this->assertSame(0, DB::table('plugin_not_found_log')->count());

        // Editors manage redirects, so they get the log too; authors do not.
        $this->actingAs(User::factory()->editor()->create())->get('/admin/plugin/not-found-log')->assertOk();
        $this->actingAs(User::factory()->author()->create())->get('/admin/plugin/not-found-log')->assertForbidden();
    }

    public function test_deleting_a_plugin_removes_its_tables_settings_and_files(): void
    {
        $admin = User::factory()->create();
        $manager = app(PluginManager::class);
        $manager->enable('not-found-log');
        $manager->saveSettings($manager->find('not-found-log'), ['ignore' => '/x', 'keep_days' => 5]);

        $this->actingAs($admin)->delete('/admin/plugins/not-found-log')->assertSessionHasErrors('plugin');

        $this->actingAs($admin)->post('/admin/plugins/not-found-log/disable');
        $this->assertTrue(Schema::hasTable('plugin_not_found_log'), 'Disabling keeps the data');

        $this->actingAs($admin)->delete('/admin/plugins/not-found-log')->assertSessionHasNoErrors();
        $this->assertFalse(Schema::hasTable('plugin_not_found_log'));
        $this->assertDirectoryDoesNotExist($this->dir.'/not-found-log');
        $this->assertArrayNotHasKey('not-found-log', (array) Setting::get('plugins.settings', []));
    }

    public function test_a_plugin_that_throws_does_not_take_the_site_down(): void
    {
        $this->plugin('broken-boot', [
            'name' => 'Broken boot', 'version' => '1.0.0',
            'namespace' => 'BrokenBoot\\', 'class' => 'BrokenBoot\\Plugin',
        ], ['src/Plugin.php' => '<?php namespace BrokenBoot; class Plugin extends \App\Plugins\Plugin { public function boot(\App\Plugins\PluginApi $zee): void { $zee->head("<meta name=\"before\">"); throw new \RuntimeException("Boom at boot"); } }']);
        $this->plugin('broken-hook', [
            'name' => 'Broken hook', 'version' => '1.0.0',
            'namespace' => 'BrokenHook\\', 'class' => 'BrokenHook\\Plugin',
        ], ['src/Plugin.php' => '<?php namespace BrokenHook; class Plugin extends \App\Plugins\Plugin { public function boot(\App\Plugins\PluginApi $zee): void { $zee->head(fn () => throw new \RuntimeException("Boom in head")); $zee->head("<meta name=\"fine\">"); } }']);

        Setting::put(['plugins.enabled' => ['broken-boot', 'broken-hook']]);
        Page::factory()->create(['slug' => 'start', 'is_home' => true]);
        $manager = $this->bootPlugins();

        $this->get('/')->assertOk()
            ->assertSee('<meta name="fine">', false)
            ->assertDontSee('<meta name="before">', false);

        $errors = $manager->errors();
        $this->assertSame('Boom at boot', $errors['broken-boot']);
        $this->assertSame('head: Boom in head', $errors['broken-hook']);

        $this->actingAs(User::factory()->create())->get('/admin/plugins')->assertSee('Boom at boot');
    }

    public function test_safe_mode_boots_nothing(): void
    {
        Setting::put(['plugins.enabled' => ['site-verification']]);
        config(['zeems.plugins.safe_mode' => true]);
        $manager = $this->bootPlugins();

        $this->assertFalse($manager->isBooted('site-verification'));
        $this->actingAs(User::factory()->create())->get('/admin/plugins')->assertSee('Safe mode is on');
    }

    public function test_installing_and_updating_from_a_zip(): void
    {
        $admin = User::factory()->create();
        File::deleteDirectory($this->dir.'/callout');

        $json = fn ($version) => json_encode(['name' => 'Hello', 'version' => $version, 'namespace' => 'Hello\\', 'class' => 'Hello\\Plugin']);
        $php = '<?php namespace Hello; class Plugin extends \App\Plugins\Plugin { public function boot(\App\Plugins\PluginApi $zee): void { $zee->head("<meta name=\"hello\" content=\"'.'v".$this->manifest->version()."\">"); } }';

        $zip = $this->zip(['hello-1.0.0/plugin.json' => $json('1.0.0'), 'hello-1.0.0/src/Plugin.php' => $php]);
        $this->actingAs($admin)->post('/admin/plugins', ['plugin' => new UploadedFile($zip, 'hello.zip', 'application/zip', null, true)])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Hello was installed. Enable it when you are ready.');
        $this->assertFileExists($this->dir.'/hello/src/Plugin.php');

        $this->actingAs($admin)->post('/admin/plugins/hello/enable');

        $zip = $this->zip(['plugin.json' => $json('1.1.0'), 'src/Plugin.php' => $php, 'README.md' => 'x']);
        rename($zip, $renamed = dirname($zip).'/hello.zip');
        $this->actingAs($admin)->post('/admin/plugins', ['plugin' => new UploadedFile($renamed, 'hello.zip', 'application/zip', null, true)])
            ->assertSessionHas('status', 'Hello was updated from 1.0.0 to 1.1.0.');
        $this->assertTrue(app(PluginManager::class)->isEnabled('hello'));

        // An older version does not replace an enabled one.
        $zip = $this->zip(['hello/plugin.json' => $json('0.9.0')]);
        $this->actingAs($admin)->post('/admin/plugins', ['plugin' => new UploadedFile($zip, 'hello.zip', 'application/zip', null, true)])
            ->assertSessionHasErrors('plugin');
        $this->assertStringContainsString('"1.1.0"', file_get_contents($this->dir.'/hello/plugin.json'));

        Page::factory()->create(['slug' => 'start', 'is_home' => true]);
        $this->bootPlugins();
        auth()->logout();
        $this->get('/')->assertSee('<meta name="hello" content="v1.1.0">', false);
    }

    public function test_unsafe_zips_are_refused(): void
    {
        $admin = User::factory()->create();
        $ok = json_encode(['name' => 'Evil', 'version' => '1.0.0']);

        foreach ([
            ['evil/plugin.json' => $ok, '../escape.php' => '<?php'],
            ['evil/plugin.json' => $ok, 'evil/../../x.php' => '<?php'],
            ['readme.txt' => 'no manifest'],
            ['a/plugin.json' => $ok, 'b/plugin.json' => $ok],
        ] as $files) {
            $zip = $this->zip($files);
            $this->actingAs($admin)->post('/admin/plugins', ['plugin' => new UploadedFile($zip, 'evil.zip', 'application/zip', null, true)])
                ->assertSessionHasErrors('plugin');
        }

        $this->assertFileDoesNotExist(dirname($this->dir).'/escape.php');
        $this->assertDirectoryDoesNotExist($this->dir.'/evil');
        $this->assertSame([], glob($this->dir.'/.installing-*'));
    }

    public function test_uploads_can_be_turned_off(): void
    {
        config(['zeems.plugins.uploads' => false]);
        $zip = $this->zip(['x/plugin.json' => json_encode(['name' => 'X', 'version' => '1.0.0'])]);

        $this->actingAs(User::factory()->create())->get('/admin/plugins')->assertSee('Uploads are turned off');
        $this->actingAs(User::factory()->create())->post('/admin/plugins', ['plugin' => new UploadedFile($zip, 'x.zip', 'application/zip', null, true)])
            ->assertForbidden();
    }

    public function test_filters_static_files_and_page_html(): void
    {
        $this->plugin('feed', [
            'name' => 'Feed', 'version' => '1.0.0', 'namespace' => 'Feed\\', 'class' => 'Feed\\Plugin',
        ], ['src/Plugin.php' => '<?php namespace Feed; class Plugin extends \App\Plugins\Plugin { public function boot(\App\Plugins\PluginApi $zee): void {
            $zee->staticFiles(fn () => ["feed.xml" => "<rss/>", "../escape.txt" => "no", "index.html" => "no"]);
            $zee->filter("page.html", fn (string $html) => $html."<p>Filtered</p>");
        } }']);
        Setting::put(['plugins.enabled' => ['feed'], 'site.mode' => 'static', 'site.url' => 'https://www.example.com']);
        Page::factory()->create(['slug' => 'start', 'is_home' => true]);
        $this->bootPlugins();

        app(StaticSiteBuilder::class)->build();
        $out = config('zeems.static.path');

        $this->assertSame('<rss/>', file_get_contents($out.'/feed.xml'));
        $this->assertStringContainsString('<p>Filtered</p>', file_get_contents($out.'/index.html'));
        $this->assertFileDoesNotExist(dirname($out).'/escape.txt');
    }

    public function test_plugin_settings_validate_and_keep_passwords(): void
    {
        $this->plugin('keys', ['name' => 'Keys', 'version' => '1.0.0', 'settings' => [
            ['key' => 'url', 'type' => 'url', 'label' => 'URL'],
            ['key' => 'token', 'type' => 'password', 'label' => 'Token'],
            ['key' => 'mode', 'type' => 'select', 'label' => 'Mode', 'options' => ['a' => 'A', 'b' => 'B'], 'default' => 'a'],
        ]]);
        $admin = User::factory()->create();
        $this->freshManager();

        $this->actingAs($admin)->put('/admin/plugins/keys/settings', ['url' => 'nope', 'mode' => 'c'])->assertSessionHasErrors(['url', 'mode']);
        $this->actingAs($admin)->put('/admin/plugins/keys/settings', ['url' => 'https://x.test', 'token' => 'secret-1', 'mode' => 'b'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put('/admin/plugins/keys/settings', ['url' => 'https://x.test', 'token' => '', 'mode' => 'b']);

        $manager = app(PluginManager::class);
        $this->assertSame('secret-1', $manager->setting('keys', 'token'));
        $this->assertNotSame('secret-1', Setting::get('plugins.settings')['keys']['token']);
        $this->assertSame('b', $manager->setting('keys', 'mode'));

        $this->actingAs($admin)->get('/admin/plugins/keys/settings')->assertOk()->assertDontSee('secret-1');
    }
}
