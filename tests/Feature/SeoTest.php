<?php

namespace Tests\Feature;

use App\Blocks\BlockRenderer;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    public function test_the_sitemap_lists_indexable_published_pages(): void
    {
        Page::factory()->create(['slug' => 'home', 'is_home' => true]);
        Page::factory()->create(['slug' => 'visible']);
        Page::factory()->create(['slug' => 'hidden', 'noindex' => true]);
        Page::factory()->create(['slug' => 'copy', 'canonical_url' => 'https://elsewhere.test/original']);
        Page::factory()->draft()->create(['slug' => 'draft']);

        $response = $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $xml = simplexml_load_string($response->getContent());
        $urls = [];
        foreach ($xml->url as $url) {
            $urls[] = (string) $url->loc;
        }

        $this->assertSame([url('/'), url('/visible')], $urls);
    }

    public function test_robots_txt_points_to_the_sitemap(): void
    {
        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Disallow: /admin')
            ->assertSee('Sitemap: '.url('sitemap.xml'));
    }

    public function test_discouraging_indexing_blocks_crawlers_everywhere(): void
    {
        Setting::put(['seo.discourage_indexing' => true]);
        Page::factory()->create(['slug' => 'page']);

        $this->get('/robots.txt')->assertSee("Disallow: /\n", false)->assertDontSee('Sitemap:');
        $this->get('/sitemap.xml')->assertDontSee('<url>', false);
        $this->get('/page')->assertSee('<meta name="robots" content="noindex, follow">', false);
    }

    public function test_page_seo_overrides(): void
    {
        Setting::put(['seo.default_og_image' => 'https://cdn.test/default.png']);

        Page::factory()->create([
            'slug' => 'custom',
            'meta_title' => 'Exactly this title',
            'canonical_url' => 'https://example.test/original',
            'og_image' => 'https://cdn.test/custom.png',
        ]);
        Page::factory()->create(['slug' => 'plain', 'blocks' => BlockRenderer::fromMarkdown('Some **bold** words here.')]);

        $this->get('/custom')
            ->assertSee('<title>Exactly this title</title>', false)
            ->assertSee('<link rel="canonical" href="https://example.test/original">', false)
            ->assertSee('<meta property="og:image" content="https://cdn.test/custom.png">', false)
            ->assertSee('summary_large_image');

        // Without a meta description, the start of the content is used.
        $this->get('/plain')
            ->assertSee('<meta name="description" content="Some bold words here.">', false)
            ->assertSee('<meta property="og:image" content="https://cdn.test/default.png">', false);
    }

    public function test_json_ld_cannot_break_out_of_its_script_tag(): void
    {
        Page::factory()->create(['slug' => 'xss', 'title' => '</script><script>alert(1)</script>']);

        $this->get('/xss')->assertDontSee('</script><script>alert(1)', false);
    }

    public function test_ga4_is_off_until_a_measurement_id_is_set(): void
    {
        Page::factory()->create(['slug' => 'page']);

        $this->get('/page')->assertDontSee('googletagmanager');
    }

    public function test_ga4_with_consent_mode(): void
    {
        Setting::put(['ga4.measurement_id' => 'G-ABC123XYZ']);
        Page::factory()->create(['slug' => 'page']);

        $this->get('/page')
            ->assertSee('https://www.googletagmanager.com/gtag/js?id=G-ABC123XYZ', false)
            ->assertSee("gtag('consent', 'default'", false)
            ->assertSee("analytics_storage: 'denied'", false)
            ->assertSee('id="zeems-consent"', false)
            ->assertSee('data-zeems-consent', false);
    }

    public function test_ga4_without_consent_mode(): void
    {
        Setting::put(['ga4.measurement_id' => 'G-ABC123XYZ', 'ga4.consent_mode' => false]);
        Page::factory()->create(['slug' => 'page']);

        $this->get('/page')
            ->assertSee('googletagmanager', false)
            ->assertDontSee("gtag('consent'", false)
            ->assertDontSee('id="zeems-consent"', false);
    }

    public function test_ga4_skips_signed_in_users_unless_asked_not_to(): void
    {
        Setting::put(['ga4.measurement_id' => 'G-ABC123XYZ']);
        Page::factory()->create(['slug' => 'page']);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/page')->assertDontSee('googletagmanager');

        Setting::put(['ga4.exclude_signed_in' => false]);
        $this->actingAs($user)->get('/page')->assertSee('googletagmanager');
    }
}
