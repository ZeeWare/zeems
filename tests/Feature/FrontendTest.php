<?php

namespace Tests\Feature;

use App\Blocks\BlockRenderer;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FrontendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Zee Site', 'site.locale' => 'en']);
    }

    public function test_a_published_page_renders_with_its_seo_tags(): void
    {
        Page::factory()->create([
            'title' => 'About us',
            'slug' => 'about',
            'blocks' => BlockRenderer::fromMarkdown("Intro text.\n\n## Team"),
            'meta_description' => 'All about us.',
        ]);

        $this->get('/about')
            ->assertOk()
            ->assertSee('<title>About us – Zee Site</title>', false)
            ->assertSee('<meta name="description" content="All about us.">', false)
            ->assertSee('<link rel="canonical" href="'.url('/about').'">', false)
            ->assertSee('<meta name="robots" content="index, follow, max-image-preview:large">', false)
            ->assertSee('<meta property="og:title" content="About us – Zee Site">', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertSee('<h2>Team</h2>', false);
    }

    public function test_the_home_page(): void
    {
        Setting::put(['site.tagline' => 'Fast sites']);
        Page::factory()->create(['title' => 'Start', 'slug' => 'start', 'is_home' => true]);

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Zee Site – Fast sites</title>', false)
            ->assertSee('"@type":"WebSite"', false);

        // One URL per page.
        $this->get('/start')->assertRedirect('/')->assertStatus(301);
    }

    public function test_the_home_page_works_without_any_pages(): void
    {
        $this->get('/')->assertOk()->assertSee('Zee Site');
    }

    public function test_drafts_and_scheduled_pages_are_hidden_from_visitors_but_not_staff(): void
    {
        Page::factory()->draft()->create(['slug' => 'secret']);
        Page::factory()->create(['slug' => 'later', 'published_at' => now()->addDay()]);

        $this->get('/secret')->assertNotFound();
        $this->get('/later')->assertNotFound();

        $this->actingAs(User::factory()->create())
            ->get('/secret')
            ->assertOk()
            ->assertSee('noindex', false)
            ->assertSee('Draft');
    }

    public function test_upper_case_addresses_redirect_to_lower_case(): void
    {
        Page::factory()->create(['slug' => 'contact']);

        $this->get('/Contact')->assertRedirect('/contact')->assertStatus(301);
    }

    public function test_changing_a_slug_redirects_the_old_address_without_chains(): void
    {
        $page = Page::factory()->create(['slug' => 'first']);
        $page->update(['slug' => 'second']);
        $page->update(['slug' => 'third']);

        $this->get('/first')->assertRedirect('/third')->assertStatus(301);
        $this->get('/second')->assertRedirect('/third');
        $this->get('/third')->assertOk();
        $this->assertSame(1, Redirect::firstWhere('from_path', '/first')->hits);

        // Moving back to an old address removes the redirect that would hide the page.
        $page->update(['slug' => 'first']);
        $this->get('/first')->assertOk();
    }

    public function test_unknown_pages_get_the_themes_404(): void
    {
        $this->get('/nothing-here')
            ->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('noindex', false);
    }

    public function test_only_one_home_page(): void
    {
        $a = Page::factory()->create(['is_home' => true]);
        $b = Page::factory()->create(['is_home' => true]);

        $this->assertFalse($a->fresh()->is_home);
        $this->assertTrue($b->fresh()->is_home);
    }

    public function test_theme_assets_are_served_and_cannot_escape_the_assets_folder(): void
    {
        $this->get('/themes/zee-starter/theme.css')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/css; charset=utf-8');

        $this->get('/themes/zee-starter/../theme.json')->assertNotFound();
        $this->get('/themes/zee-starter/%2e%2e/theme.json')->assertNotFound();
        $this->get('/themes/zee-starter/../templates/layout.blade.php')->assertNotFound();
        $this->get('/themes/missing/theme.css')->assertNotFound();
    }

    public function test_the_site_speaks_its_language(): void
    {
        Setting::put(['site.locale' => 'sv']);

        $this->get('/nothing-here')->assertSee('Sidan hittades inte')->assertSee('<html lang="sv">', false);
    }
}
