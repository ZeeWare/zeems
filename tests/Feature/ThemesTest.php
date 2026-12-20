<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Static\StaticSiteBuilder;
use App\Theme\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class ThemesTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Theme Zee', 'site.locale' => 'en', 'static.auto_build' => false]);

        $this->dir = $this->tempDir.'/themes';
        File::copyDirectory(base_path('themes'), $this->dir);
        config(['zeems.themes.path' => $this->dir]);
        $this->app->forgetInstance(ThemeManager::class);
    }

    private function calm(array $manifest = []): array
    {
        return [
            'calm/theme.json' => json_encode($manifest + ['name' => 'Calm', 'version' => '1.0.0', 'description' => 'Quiet.', 'screenshot' => 'shot.png']),
            'calm/templates/home.blade.php' => "@extends('theme::layout')\n@section('content')<p class=\"calm\">Calm home</p>@endsection",
            'calm/assets/shot.png' => 'png',
        ];
    }

    private function zip(array $files): UploadedFile
    {
        $path = $this->tempDir.'/'.uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        return new UploadedFile($path, 'theme.zip', 'application/zip', null, true);
    }

    private function install(array $files): void
    {
        foreach ($files as $name => $contents) {
            File::ensureDirectoryExists(dirname($this->dir.'/'.$name));
            file_put_contents($this->dir.'/'.$name, $contents);
        }
        app(ThemeManager::class)->refresh();
    }

    public function test_the_themes_page_lists_installed_themes(): void
    {
        $this->install($this->calm());

        $this->actingAs(User::factory()->create())->get('/admin/themes')
            ->assertOk()
            ->assertSee('Zee Starter')
            ->assertSee('Calm')
            ->assertSee('/themes/calm/shot.png', false)
            ->assertSee('Add a theme');
    }

    public function test_only_administrators_manage_themes(): void
    {
        $this->actingAs(User::factory()->editor()->create())->get('/admin/themes')->assertForbidden();
        $this->actingAs(User::factory()->editor()->create())->post('/admin/themes/zee-starter/activate')->assertForbidden();
        $this->actingAs(User::factory()->editor()->create())->get('/admin')->assertDontSee(url('/admin/themes'));
    }

    public function test_installing_a_theme_from_a_zip(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->post('/admin/themes', ['theme' => $this->zip($this->calm())])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Calm was installed. Preview it, then activate it when you are ready.');
        $this->assertFileExists($this->dir.'/calm/templates/home.blade.php');

        $this->actingAs($admin)->post('/admin/themes', ['theme' => $this->zip($this->calm(['version' => '1.1.0']))])
            ->assertSessionHas('status', 'Calm was updated from 1.0.0 to 1.1.0.');

        // No templates folder, a path out of the folder, or a plugin instead of a theme.
        foreach ([
            ['bare/theme.json' => json_encode(['name' => 'Bare', 'version' => '1.0.0'])],
            ['evil/theme.json' => json_encode(['name' => 'Evil', 'version' => '1.0.0']), 'evil/templates/x.blade.php' => 'x', '../x.php' => '<?php'],
            ['p/plugin.json' => json_encode(['name' => 'P', 'version' => '1.0.0'])],
        ] as $files) {
            $this->actingAs($admin)->post('/admin/themes', ['theme' => $this->zip($files)])->assertSessionHasErrors('theme');
        }

        $this->assertDirectoryDoesNotExist($this->dir.'/bare');
        $this->assertDirectoryDoesNotExist($this->dir.'/evil');
        $this->assertSame([], glob($this->dir.'/.installing-*'));
    }

    public function test_uploads_can_be_turned_off(): void
    {
        config(['zeems.themes.uploads' => false]);

        $this->actingAs(User::factory()->create())->get('/admin/themes')->assertSee('Uploads are turned off');
        $this->actingAs(User::factory()->create())->post('/admin/themes', ['theme' => $this->zip($this->calm())])->assertForbidden();
    }

    public function test_previewing_a_theme_shows_it_only_to_the_administrator(): void
    {
        $this->install($this->calm());
        Page::factory()->create(['slug' => 'start', 'is_home' => true, 'title' => 'Welcome']);
        $admin = User::factory()->create();

        $this->actingAs($admin)->post('/admin/themes/calm/preview')->assertRedirect(url('/'));

        $this->actingAs($admin)->get('/')
            ->assertSee('Calm home')
            ->assertSee('id="zeems-theme-preview"', false)
            ->assertSee('You are previewing the theme Calm.')
            ->assertSee('/themes/calm/theme.css', false)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($admin)->get('/admin/themes')->assertSee('Stop preview');
        $this->assertSame('zee-starter', Setting::get('theme.active', 'zee-starter'));

        // Static builds use the active theme, even when the administrator previewing starts them.
        Setting::put(['site.mode' => 'static', 'static.url' => 'https://www.example.com']);
        app(StaticSiteBuilder::class)->build();
        $html = file_get_contents(config('zeems.static.path').'/index.html');
        $this->assertStringNotContainsString('Calm home', $html);
        $this->assertStringNotContainsString('zeems-theme-preview', $html);
        Setting::put(['site.mode' => 'dynamic']);

        // Visitors see the active theme.
        auth()->logout();
        $this->get('/')->assertSee('Welcome')->assertDontSee('Calm home')->assertDontSee('zeems-theme-preview');

        $this->actingAs($admin)->post('/admin/themes/preview/stop')->assertRedirect(route('admin.themes.index'));
        $this->actingAs($admin)->get('/')->assertDontSee('Calm home');
    }

    public function test_a_preview_in_the_session_of_a_user_who_cannot_manage_themes_is_ignored(): void
    {
        $this->install($this->calm());
        $this->actingAs(User::factory()->editor()->create())
            ->withSession([ThemeManager::PREVIEW_SESSION_KEY => 'calm'])
            ->get('/')->assertDontSee('Calm home');
    }

    public function test_activating_and_deleting_themes(): void
    {
        $this->install($this->calm());
        $admin = User::factory()->create();

        $this->actingAs($admin)->post('/admin/themes/calm/activate')
            ->assertSessionHas('status', 'Calm is now the active theme.');
        $this->assertSame('calm', Setting::get('theme.active'));

        auth()->logout();
        $this->get('/')->assertSee('Calm home');

        // Neither the active nor the default theme can be deleted.
        $this->actingAs($admin)->delete('/admin/themes/calm')->assertSessionHasErrors('theme');
        $this->actingAs($admin)->delete('/admin/themes/zee-starter')->assertSessionHasErrors('theme');

        $this->actingAs($admin)->post('/admin/themes/zee-starter/activate');
        $this->actingAs($admin)->delete('/admin/themes/calm')->assertSessionHas('status', 'Calm was deleted.');
        $this->assertDirectoryDoesNotExist($this->dir.'/calm');
        $this->actingAs($admin)->delete('/admin/themes/no-such-theme')->assertSessionHasErrors('theme');
    }

    public function test_a_theme_for_another_zeems_version_cannot_be_activated(): void
    {
        $this->install($this->calm(['requires' => ['zeems' => '>=99']]));
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/admin/themes')->assertSee('Requires ZeeMS &gt;=99', false);
        $this->actingAs($admin)->post('/admin/themes/calm/activate')->assertSessionHasErrors('theme');
        $this->actingAs($admin)->post('/admin/themes/calm/preview')->assertSessionHasErrors('theme');
        $this->assertNotSame('calm', Setting::get('theme.active'));
    }

    public function test_the_theme_is_no_longer_chosen_in_the_settings(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/settings')->assertOk()->assertDontSee('name="theme"', false);
    }
}
