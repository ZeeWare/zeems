<?php

namespace Tests\Feature;

use App\Blocks\BlockRenderer;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        $this->user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    public function test_admin_pages_require_sign_in(): void
    {
        foreach (['/admin/pages', '/admin/pages/create', '/admin/redirects', '/admin/settings', '/admin/publish'] as $url) {
            $this->get($url)->assertRedirect(route('admin.login'));
        }
    }

    public function test_every_admin_screen_renders(): void
    {
        $page = Page::factory()->create();
        Redirect::create(['from_path' => '/a', 'to_path' => '/b']);

        foreach (['/admin', '/admin/pages', '/admin/pages/create', "/admin/pages/{$page->id}/edit", '/admin/redirects', '/admin/settings', '/admin/publish'] as $url) {
            $this->actingAs($this->user)->get($url)->assertOk();
        }
    }

    public function test_creating_a_page_makes_a_slug_from_the_title(): void
    {
        $this->actingAs($this->user)
            ->post('/admin/pages', ['title' => 'Om oss & våra tjänster', 'status' => 'published', 'blocks' => json_encode(BlockRenderer::fromMarkdown('Hej'))])
            ->assertSessionHasNoErrors();

        $page = Page::firstOrFail();
        $this->assertSame('om-oss-vara-tjanster', $page->slug);
        $this->assertSame($this->user->id, $page->author_id);
        $this->assertNotNull($page->published_at);
        $this->get('/om-oss-vara-tjanster')->assertOk();
    }

    public function test_slugs_must_be_unique_valid_and_not_reserved(): void
    {
        Page::factory()->create(['slug' => 'taken']);

        foreach (['taken', 'admin', 'sitemap.xml', 'Not Valid', 'a--b'] as $slug) {
            $this->actingAs($this->user)
                ->post('/admin/pages', ['title' => 'X', 'slug' => $slug, 'status' => 'draft'])
                ->assertSessionHasErrors('slug');
        }

        // Generated slugs avoid both.
        $this->assertSame('admin-2', Page::uniqueSlug('Admin'));
        $this->assertSame('taken-2', Page::uniqueSlug('Taken'));
    }

    public function test_updating_a_slug_creates_a_redirect(): void
    {
        $page = Page::factory()->create(['slug' => 'old']);

        $this->actingAs($this->user)
            ->put("/admin/pages/{$page->id}", ['title' => $page->title, 'slug' => 'new', 'status' => 'published'])
            ->assertRedirect("/admin/pages/{$page->id}/edit");

        $this->assertSame('/new', Redirect::firstWhere('from_path', '/old')->to_path);
    }

    public function test_deleting_a_page(): void
    {
        $page = Page::factory()->create();

        $this->actingAs($this->user)->delete("/admin/pages/{$page->id}")->assertRedirect('/admin/pages');

        $this->assertModelMissing($page);
    }

    public function test_managing_redirects(): void
    {
        $this->actingAs($this->user)
            ->post('/admin/redirects', ['from_path' => 'Old-Page/', 'to_path' => '/new-page', 'status_code' => 301])
            ->assertSessionHasNoErrors();

        $redirect = Redirect::firstOrFail();
        $this->assertSame('/old-page', $redirect->from_path);
        $this->get('/old-page')->assertRedirect('/new-page');

        $this->actingAs($this->user)
            ->post('/admin/redirects', ['from_path' => '/x', 'to_path' => 'javascript:alert(1)', 'status_code' => 301])
            ->assertSessionHasErrors('to_path');

        $this->actingAs($this->user)->delete("/admin/redirects/{$redirect->id}");
        $this->assertModelMissing($redirect);
    }

    public function test_saving_settings(): void
    {
        $this->actingAs($this->user)
            ->put('/admin/settings', [
                'site_name' => 'New name',
                'site_tagline' => 'Tagline',
                'theme' => 'zee-starter',
                'site_mode' => 'dynamic',
                'ga4_measurement_id' => ' g-abc123xyz ',
                'ga4_consent_mode' => '1',
                'ga4_exclude_signed_in' => '0',
                'seo_discourage_indexing' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('New name', Setting::get('site.name'));
        $this->assertSame('G-ABC123XYZ', Setting::get('ga4.measurement_id'));
        $this->assertTrue(Setting::get('ga4.consent_mode'));
        $this->assertFalse(Setting::get('ga4.exclude_signed_in'));
        $this->assertTrue(Setting::get('seo.discourage_indexing'));
    }

    public function test_settings_reject_an_invalid_measurement_id(): void
    {
        $this->actingAs($this->user)
            ->put('/admin/settings', ['site_name' => 'X', 'theme' => 'zee-starter', 'ga4_measurement_id' => 'UA-12345-1'])
            ->assertSessionHasErrors('ga4_measurement_id');
    }

    public function test_the_dashboard_counts_seo_issues(): void
    {
        Page::factory()->count(2)->create(['meta_description' => null]);
        Page::factory()->create(['meta_description' => 'Fine']);

        $this->actingAs($this->user)->get('/admin')
            ->assertOk()
            ->assertViewHas('seo', fn ($seo) => $seo['published'] === 3 && $seo['missing_description'] === 2);
    }
}
