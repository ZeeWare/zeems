<?php

namespace Tests\Feature;

use App\Blocks\BlockRenderer;
use App\Jobs\BuildStaticSite;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Models\User;
use App\Static\StaticSite;
use App\Static\StaticSiteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class StaticSiteTest extends TestCase
{
    use RefreshDatabase;

    private string $out;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        $this->out = config('zeems.static.path');

        Setting::put([
            'site.name' => 'Static Zee',
            'site.locale' => 'en',
            'site.mode' => 'static',
            'site.url' => 'https://www.example.com',
            'static.auto_build' => false,
            'ga4.measurement_id' => 'G-STATIC123',
        ]);
    }

    private function file(string $path): string
    {
        $this->assertFileExists($this->out.'/'.$path);

        return file_get_contents($this->out.'/'.$path);
    }

    public function test_it_builds_every_published_page_and_the_seo_files(): void
    {
        Page::factory()->create(['title' => 'Start', 'slug' => 'start', 'is_home' => true]);
        Page::factory()->create(['title' => 'About', 'slug' => 'about', 'blocks' => BlockRenderer::fromMarkdown('## Team')]);
        Page::factory()->draft()->create(['slug' => 'secret']);
        Page::factory()->create(['slug' => 'later', 'published_at' => now()->addDay()]);

        $result = app(StaticSiteBuilder::class)->build();

        $this->assertSame(2, $result->pages);
        $this->assertStringContainsString('<h1>Start</h1>', $this->file('index.html'));

        $about = $this->file('about/index.html');
        $this->assertStringContainsString('<h2>Team</h2>', $about);
        $this->assertStringContainsString('<link rel="canonical" href="https://www.example.com/about">', $about);
        $this->assertStringContainsString('href="https://www.example.com/themes/zee-starter/theme.css', $about);
        $this->assertStringContainsString('G-STATIC123', $about);
        $this->assertStringContainsString('id="zeems-consent"', $about);

        $this->assertFileDoesNotExist($this->out.'/secret/index.html');
        $this->assertFileDoesNotExist($this->out.'/later/index.html');
        $this->assertFileDoesNotExist($this->out.'/start/index.html');

        $this->assertStringContainsString('Page not found', $this->file('404.html'));
        $this->assertStringContainsString('<loc>https://www.example.com/about</loc>', $this->file('sitemap.xml'));
        $this->assertStringContainsString('Sitemap: https://www.example.com/sitemap.xml', $this->file('robots.txt'));
        $this->assertFileExists($this->out.'/themes/zee-starter/theme.css');
        $this->assertFileExists($this->out.'/.zeems-build');

        $this->assertFalse(StaticSite::needsBuild());
        $this->assertSame(2, StaticSite::lastBuild()['pages']);
    }

    public function test_a_build_started_by_a_signed_in_user_renders_as_a_visitor(): void
    {
        Page::factory()->create(['slug' => 'about']);
        Page::factory()->draft()->create(['slug' => 'secret']);

        $this->actingAs(User::factory()->create())
            ->post('/admin/publish')
            ->assertRedirect(route('admin.publish.show'))
            ->assertSessionHasNoErrors();

        $about = $this->file('about/index.html');
        $this->assertStringNotContainsString('staff-bar', $about);
        $this->assertStringNotContainsString('/admin/pages', $about);
        // GA is kept for visitors even though the builder was signed in.
        $this->assertStringContainsString('G-STATIC123', $about);
        $this->assertFileDoesNotExist($this->out.'/secret/index.html');

        // The admin's own request is untouched: links still point at the admin host.
        $this->get('/admin/publish')->assertSee(route('admin.publish.build'), false);
    }

    public function test_redirects_are_written_for_static_hosts(): void
    {
        $page = Page::factory()->create(['slug' => 'old-name']);
        $page->update(['slug' => 'new-name']);
        Redirect::create(['from_path' => '/elsewhere', 'to_path' => 'https://other.test/', 'status_code' => 302]);

        app(StaticSiteBuilder::class)->build();

        $this->assertSame("/elsewhere https://other.test/ 302\n/old-name /new-name 301\n", $this->file('_redirects'));
        $fallback = $this->file('old-name/index.html');
        $this->assertStringContainsString('url=https://www.example.com/new-name', $fallback);
        $this->assertStringContainsString('noindex', $fallback);
    }

    public function test_a_rebuild_replaces_the_previous_build(): void
    {
        $page = Page::factory()->create(['slug' => 'temporary']);
        app(StaticSiteBuilder::class)->build();
        $this->assertFileExists($this->out.'/temporary/index.html');

        $page->delete();
        app(StaticSiteBuilder::class)->build();

        $this->assertFileDoesNotExist($this->out.'/temporary/index.html');
        $this->assertSame([], glob($this->out.'.*'), 'No temporary folders are left behind.');
    }

    public function test_it_refuses_to_replace_a_folder_it_did_not_create(): void
    {
        mkdir($this->out);
        file_put_contents($this->out.'/important.txt', 'keep me');

        try {
            app(StaticSiteBuilder::class)->build();
            $this->fail('The build should have refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not created by ZeeMS', $e->getMessage());
        }

        $this->assertSame('keep me', file_get_contents($this->out.'/important.txt'));
    }

    public function test_the_build_url_can_be_overridden(): void
    {
        Page::factory()->create(['slug' => 'about']);

        $this->artisan('zeems:build', ['--url' => 'https://cdn.example.org/site'])->assertSuccessful();

        $this->assertStringContainsString('href="https://cdn.example.org/site/about"', $this->file('about/index.html'));
    }

    public function test_the_command_respects_the_mode(): void
    {
        Setting::put(['site.mode' => 'dynamic']);

        $this->artisan('zeems:build')->assertFailed();
        $this->artisan('zeems:build', ['--if-needed' => true])->assertSuccessful();
        $this->assertDirectoryDoesNotExist($this->out);
        $this->artisan('zeems:build', ['--force' => true])->assertSuccessful();
        $this->assertFileExists($this->out.'/index.html');
    }

    public function test_scheduled_pages_trigger_a_build_when_they_go_live(): void
    {
        $this->artisan('zeems:build')->assertSuccessful();
        $this->assertFalse(StaticSite::needsBuild());

        Page::factory()->create(['slug' => 'news', 'published_at' => now()->addHour()]);
        Setting::put(['static.dirty' => false]); // as if built after scheduling

        $this->assertFalse(StaticSite::needsBuild());

        $this->travel(2)->hours();
        $this->assertTrue(StaticSite::needsBuild());

        $this->artisan('zeems:build', ['--if-needed' => true])->assertSuccessful();
        $this->assertFileExists($this->out.'/news/index.html');
    }

    public function test_changes_mark_the_site_as_outdated_and_queue_one_build(): void
    {
        $this->artisan('zeems:build')->assertSuccessful();
        Bus::fake();
        Setting::put(['static.auto_build' => true]);

        Page::factory()->create();
        Page::factory()->create();

        $this->assertTrue(StaticSite::needsBuild());
        Bus::assertDispatchedAfterResponse(BuildStaticSite::class, 1);
    }

    public function test_saving_a_page_in_the_admin_rebuilds_the_site_after_the_response(): void
    {
        Setting::put(['static.auto_build' => true]);

        $this->actingAs(User::factory()->create())
            ->post('/admin/pages', ['title' => 'Fresh news', 'status' => 'published', 'blocks' => json_encode(BlockRenderer::fromMarkdown('Hot off the press'))])
            ->assertSessionHasNoErrors();

        $this->assertStringContainsString('Hot off the press', $this->file('fresh-news/index.html'));
        $this->assertStringNotContainsString('staff-bar', $this->file('fresh-news/index.html'));
        $this->assertFalse(StaticSite::needsBuild());
    }

    public function test_no_builds_in_dynamic_mode(): void
    {
        Bus::fake();
        Setting::put(['site.mode' => 'dynamic', 'static.auto_build' => true]);

        Page::factory()->create();

        Bus::assertNothingDispatched();
    }

    public function test_pages_served_by_laravel_are_marked_as_a_preview_in_static_mode(): void
    {
        Page::factory()->create(['slug' => 'about']);

        $this->get('/about')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        Setting::put(['site.mode' => 'dynamic']);
        $this->get('/about')->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_downloading_the_site_as_a_zip(): void
    {
        Page::factory()->create(['slug' => 'about']);
        app(StaticSiteBuilder::class)->build();

        $response = $this->actingAs(User::factory()->create())->get('/admin/publish/download')->assertOk();

        $zip = new ZipArchive;
        $zip->open($response->getFile()->getPathname());
        $this->assertNotFalse($zip->locateName('index.html'));
        $this->assertNotFalse($zip->locateName('about/index.html'));
        $this->assertNotFalse($zip->locateName('themes/zee-starter/theme.css'));
        $this->assertFalse($zip->locateName('.zeems-build'));
        $zip->close();
    }
}
