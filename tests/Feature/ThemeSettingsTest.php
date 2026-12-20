<?php

namespace Tests\Feature;

use App\Mcp\Registry;
use App\Models\AccessToken;
use App\Models\Media;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Packages\PackageException;
use App\Static\StaticSiteBuilder;
use App\Theme\ThemeManager;
use App\Theme\ThemeSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ThemeSettingsTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Zee Colors', 'site.locale' => 'en', 'static.auto_build' => false]);

        $this->dir = $this->tempDir.'/themes';
        File::copyDirectory(base_path('themes'), $this->dir);
        config(['zeems.themes.path' => $this->dir]);
        $this->app->forgetInstance(ThemeManager::class);
        $this->app->forgetInstance(Registry::class);
    }

    private function admin(): User
    {
        return User::factory()->create();
    }

    private function install(string $slug, array $manifest, array $files = []): void
    {
        File::ensureDirectoryExists($this->dir.'/'.$slug.'/templates');
        file_put_contents($this->dir.'/'.$slug.'/theme.json', json_encode($manifest + ['name' => ucfirst($slug), 'version' => '1.0.0']));
        foreach ($files as $name => $contents) {
            File::ensureDirectoryExists(dirname($this->dir.'/'.$slug.'/'.$name));
            file_put_contents($this->dir.'/'.$slug.'/'.$name, $contents);
        }
        app(ThemeManager::class)->refresh();
    }

    private function image(string $name = 'logo.png', int $width = 320, int $height = 80): Media
    {
        return Media::create([
            'path' => '2026/12/'.$name,
            'original_name' => $name,
            'mime_type' => 'image/png',
            'size' => 1000,
            'width' => $width,
            'height' => $height,
        ]);
    }

    /** The zee-starter form, with every value as the theme's default. */
    private function defaults(array $changes = []): array
    {
        $values = app(ThemeSettings::class)->values('zee-starter');
        $values['show_name'] = $values['show_name'] ? '1' : '0';

        return $changes + $values;
    }

    public function test_the_customize_page_shows_the_themes_settings(): void
    {
        $this->actingAs($this->admin())->get('/admin/themes')
            ->assertOk()
            ->assertSee('/admin/themes/zee-starter/customize', false);

        $this->actingAs($this->admin())->get('/admin/themes/zee-starter/customize')
            ->assertOk()
            ->assertSee('Customize Zee Starter')
            ->assertSee('Logo and icon')
            ->assertSee('Colors')
            ->assertSee('Dark mode')
            ->assertSee('name="accent"', false)
            ->assertSee('value="#1a73e8"', false)
            ->assertSee('Old style serif (Palatino)')
            ->assertSee('data-contrast="accent"', false)
            ->assertSee('<iframe', false);
    }

    public function test_only_administrators_customize_themes(): void
    {
        $editor = User::factory()->editor()->create();

        $this->actingAs($editor)->get('/admin/themes/zee-starter/customize')->assertForbidden();
        $this->actingAs($editor)->put('/admin/themes/zee-starter/customize', ['accent' => '#000000'])->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/themes/nope/customize')->assertNotFound();
    }

    public function test_colors_and_fonts_reach_every_page_as_css_custom_properties(): void
    {
        Page::factory()->create(['title' => 'Home', 'slug' => 'home', 'is_home' => true]);

        $this->actingAs($this->admin())
            ->put('/admin/themes/zee-starter/customize', $this->defaults([
                'accent' => '#C0392B',
                'accent_dark' => '#ff8a80',
                'body_font' => 'old-style',
                'font_size' => '20',
                'button_shape' => '0',
            ]))
            ->assertRedirect('/admin/themes/zee-starter/customize')
            ->assertSessionHas('status');

        // Only what differs from the theme's defaults is stored.
        $this->assertSame(
            ['accent' => '#c0392b', 'accent_dark' => '#ff8a80', 'body_font' => 'old-style', 'font_size' => 20, 'button_shape' => '0'],
            Setting::get('theme.settings')['zee-starter'],
        );

        auth()->logout();
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<style id="zeems-theme">html:root{--accent:#c0392b;', $html);
        $this->assertStringContainsString('--font-body:"Iowan Old Style", "Palatino Linotype"', $html);
        $this->assertStringContainsString('--font-size:20px', $html);
        $this->assertStringContainsString('--radius-button:0', $html);
        $this->assertStringContainsString('@media (prefers-color-scheme:dark){html:root:not([data-scheme=light]){--accent:#ff8a80', $html);
        $this->assertStringNotContainsString('data-scheme=', explode('<head>', $html)[0]);
    }

    public function test_the_site_can_always_be_light_or_dark(): void
    {
        Page::factory()->create(['title' => 'Home', 'slug' => 'home', 'is_home' => true]);
        $this->actingAs($this->admin())->put('/admin/themes/zee-starter/customize', $this->defaults(['color_scheme' => 'dark']));
        auth()->logout();

        $this->get('/')->assertSee('<html lang="en" data-scheme="dark">', false);
    }

    public function test_bad_values_are_refused(): void
    {
        $this->actingAs($this->admin())
            ->from('/admin/themes/zee-starter/customize')
            ->put('/admin/themes/zee-starter/customize', $this->defaults([
                'accent' => 'red; } body { display:none',
                'body_font' => 'comic-sans',
                'font_size' => '80',
                'button_shape' => '3px',
                'site_logo' => '/media/not-in-the-library.png',
            ]))
            ->assertSessionHasErrors(['accent', 'body_font', 'font_size', 'button_shape', 'site_logo']);

        $this->assertNull(Setting::get('theme.settings'));
    }

    public function test_a_logo_and_icon_from_the_media_library(): void
    {
        Page::factory()->create(['title' => 'Home', 'slug' => 'home', 'is_home' => true]);
        $this->image('logo.png', 320, 80);
        $this->image('icon.png', 512, 512);

        $this->actingAs($this->admin())->put('/admin/themes/zee-starter/customize', $this->defaults([
            // The picker gives full addresses; they are kept as /media/… paths.
            'site_logo' => url('/media/2026/12/logo.png'),
            'site_icon' => '/media/2026/12/icon.png',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('/media/2026/12/logo.png', Setting::get('site.logo'));
        auth()->logout();

        $html = $this->get('/')->assertOk()->getContent();
        $base = url('/');
        $this->assertStringContainsString('<img src="'.$base.'/media/2026/12/logo.png" alt="Zee Colors"', $html);
        $this->assertStringContainsString('width="320" height="80"', $html);
        $this->assertStringContainsString('<link rel="icon" href="'.$base.'/media/2026/12/icon.png" type="image/png">', $html);
        $this->assertStringContainsString('<link rel="apple-touch-icon" href="'.$base.'/media/2026/12/icon.png">', $html);
        $this->assertStringContainsString('"@type":"Organization","name":"Zee Colors","url":"'.$base.'","logo":"'.$base.'/media/2026/12/logo.png"', $html);

        // With the name shown next to it, the logo is decoration.
        $this->actingAs($this->admin())->put('/admin/themes/zee-starter/customize', $this->defaults([
            'show_name' => '1', 'site_logo' => '/media/2026/12/logo.png',
        ]));
        auth()->logout();
        $this->get('/')->assertSee('alt=""', false)->assertSee('<span>Zee Colors</span>', false);

        // A logo deleted from the library is no longer shown.
        Media::query()->where('path', '2026/12/logo.png')->delete();
        $this->get('/')->assertDontSee('logo.png')->assertSee('Zee Colors');
    }

    public function test_going_back_to_the_defaults_keeps_the_logo(): void
    {
        $this->image();
        $admin = $this->admin();
        $this->actingAs($admin)->put('/admin/themes/zee-starter/customize', $this->defaults(['accent' => '#000000', 'site_logo' => '/media/2026/12/logo.png']));

        $this->actingAs($admin)->delete('/admin/themes/zee-starter/customize')->assertRedirect('/admin/themes/zee-starter/customize');

        $this->assertArrayNotHasKey('zee-starter', (array) Setting::get('theme.settings'));
        $this->assertSame('/media/2026/12/logo.png', Setting::get('site.logo'));
        $this->assertSame('#1a73e8', app(ThemeSettings::class)->get('accent'));
    }

    public function test_each_theme_keeps_its_own_settings_and_can_bring_its_own_fonts(): void
    {
        $this->install('brand', [
            'settings' => [
                ['key' => 'ink', 'type' => 'color', 'default' => '#111111', 'css' => '--ink'],
                ['key' => 'font', 'type' => 'font', 'default' => 'theme:lexend', 'css' => '--font'],
                ['key' => 'tagline', 'type' => 'checkbox', 'default' => true],
            ],
            'fonts' => ['lexend' => ['name' => 'Lexend', 'family' => 'Lexend', 'fallback' => 'sans-serif', 'files' => [['src' => 'fonts/lexend.woff2', 'weight' => '100 900']]]],
        ], [
            'templates/home.blade.php' => "<!DOCTYPE html><html><head><x-zeems.head :seo=\"\$seo\" /></head><body>@if (\$theme->setting('tagline'))<p>Tagline on</p>@endif</body></html>",
            'assets/fonts/lexend.woff2' => 'font',
        ]);

        $admin = $this->admin();

        // Customizing a theme that is not active previews it to this administrator.
        $this->actingAs($admin)->get('/admin/themes/brand/customize')
            ->assertOk()
            ->assertSee('Brand is not the active theme')
            ->assertSee('<option value="theme:lexend"', false)
            ->assertSessionHas(ThemeManager::PREVIEW_SESSION_KEY, 'brand');

        $this->actingAs($admin)->put('/admin/themes/brand/customize', ['ink' => '#222222', 'font' => 'theme:lexend', 'tagline' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(['ink' => '#222222', 'tagline' => false], Setting::get('theme.settings')['brand']);

        // Zee Starter, still active, is untouched.
        $this->assertSame('#1a73e8', app(ThemeSettings::class)->get('accent', 'zee-starter'));

        app(ThemeManager::class)->use('brand');
        auth()->logout();
        $this->get('/')
            ->assertSee('@font-face{font-family:"Lexend";src:url("'.url('/').'/themes/brand/fonts/lexend.woff2?v=1.0.0") format("woff2");font-weight:100 900;font-style:normal;font-display:swap}', false)
            ->assertSee('html:root{--ink:#222222;--font:"Lexend", sans-serif}', false)
            ->assertDontSee('Tagline on');
    }

    public function test_settings_from_an_older_theme_version_fall_back_to_the_default(): void
    {
        Setting::put(['theme.settings' => ['zee-starter' => ['button_shape' => 'gone', 'font_size' => 99, 'accent' => '#abcdef']]]);

        $values = app(ThemeSettings::class)->values('zee-starter');

        $this->assertSame('999px', $values['button_shape']);
        $this->assertSame(18, $values['font_size']);
        $this->assertSame('#abcdef', $values['accent']);
    }

    public function test_a_theme_with_wrong_settings_is_shown_as_broken(): void
    {
        $this->install('wrong', ['settings' => [['key' => 'x', 'type' => 'text', 'css' => '--x']]]);
        $this->install('wrong-font', ['fonts' => ['a' => ['family' => 'A', 'files' => [['src' => '../../secret.woff2']]]]]);

        $all = app(ThemeManager::class)->all();
        $this->assertInstanceOf(PackageException::class, $all['wrong']);
        $this->assertStringContainsString('a text setting cannot set a CSS property', $all['wrong']->getMessage());
        $this->assertInstanceOf(PackageException::class, $all['wrong-font']);
    }

    public function test_contrast_is_measured_as_in_wcag(): void
    {
        $this->assertSame(21.0, ThemeSettings::contrast('#000000', '#ffffff'));
        $this->assertSame(1.0, ThemeSettings::contrast('#777777', '#777777'));
        $this->assertEqualsWithDelta(4.48, ThemeSettings::contrast('#777777', '#ffffff'), 0.01);

        Setting::put(['theme.settings' => ['zee-starter' => ['text' => '#dddddd']]]);
        $problems = app(ThemeSettings::class)->contrastProblems('zee-starter');

        $this->assertSame('text', $problems[0]['field']);
        $this->assertSame('background', $problems[0]['with']);
    }

    public function test_static_builds_use_the_settings(): void
    {
        Setting::put(['static.url' => 'https://www.example.com']);
        Page::factory()->create(['title' => 'Home', 'slug' => 'home', 'is_home' => true]);
        $this->image();
        Setting::put(['site.logo' => '/media/2026/12/logo.png', 'theme.settings' => ['zee-starter' => ['accent' => '#00aa00']]]);

        app(StaticSiteBuilder::class)->build();
        $html = file_get_contents(config('zeems.static.path').'/index.html');

        $this->assertStringContainsString('--accent:#00aa00', $html);
        $this->assertStringContainsString('<img src="https://www.example.com/media/2026/12/logo.png"', $html);
    }

    public function test_an_ai_assistant_can_read_and_change_the_theme_settings(): void
    {
        $this->image();
        $token = AccessToken::issue($this->admin(), 'Test')['plain'];
        $call = function (string $tool, array $arguments = []) use ($token) {
            $result = $this->withHeaders(['Authorization' => 'Bearer '.$token])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $arguments]])
                ->assertOk()->json('result');

            return [json_decode($result['content'][0]['text'], true) ?? $result['content'][0]['text'], $result['isError']];
        };

        [$data, $error] = $call('get_theme_settings');
        $this->assertFalse($error);
        $this->assertSame('zee-starter', $data['theme']);
        $this->assertSame('#1a73e8', collect($data['settings'])->firstWhere('key', 'accent')['value']);
        $this->assertArrayHasKey('old-style', $data['fonts']);

        [$data, $error] = $call('update_theme_settings', ['values' => ['accent' => '#112233', 'heading_font' => 'didone'], 'logo' => '/media/2026/12/logo.png']);
        $this->assertFalse($error);
        $this->assertSame('#112233', collect($data['settings'])->firstWhere('key', 'accent')['value']);
        $this->assertSame('/media/2026/12/logo.png', $data['logo']);
        $this->assertSame(['accent' => '#112233', 'heading_font' => 'didone'], Setting::get('theme.settings')['zee-starter']);

        // A second change keeps the first.
        $call('update_theme_settings', ['values' => ['font_size' => 16]]);
        $this->assertSame(['accent' => '#112233', 'heading_font' => 'didone', 'font_size' => 16], Setting::get('theme.settings')['zee-starter']);

        [, $error] = $call('update_theme_settings', ['values' => ['colour' => '#000000']]);
        $this->assertTrue($error);
        [, $error] = $call('update_theme_settings', ['values' => ['accent' => 'blue']]);
        $this->assertTrue($error);

        [$data] = $call('update_theme_settings', ['reset' => true]);
        $this->assertSame('#1a73e8', collect($data['settings'])->firstWhere('key', 'accent')['value']);
    }
}
