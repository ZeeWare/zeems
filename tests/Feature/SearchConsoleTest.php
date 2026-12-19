<?php

namespace Tests\Feature;

use App\Analytics\SearchConsoleClient;
use App\Analytics\SearchConsoleReports;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SearchConsoleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Carbon::setTestNow('2026-12-20 12:00:00');
        $this->admin = User::factory()->create();
        Setting::put(['site.name' => 'Zee', 'site.locale' => 'sv', 'site.url' => 'https://zee.se', 'static.auto_build' => false]);
        Http::preventStrayRequests();
    }

    private function connect(string $property = 'sc-domain:zee.se'): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        Setting::put([
            'gsc.property' => $property,
            'ga4.credentials' => Crypt::encryptString(json_encode([
                'type' => 'service_account', 'client_email' => 'reader@zee.iam.gserviceaccount.com', 'private_key' => $pem,
            ])),
        ]);
    }

    /** Search Console's answers, by what is asked for. */
    private function fakeGoogle(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.gsc', 'expires_in' => 3599]),
            'searchconsole.googleapis.com/*' => function (Request $request) {
                $body = $request->data();
                $previous = ($body['startDate'] ?? '') < '2026-11-20';
                $row = fn (array $keys, int $clicks, int $impressions, float $position) => ['keys' => $keys, 'clicks' => $clicks, 'impressions' => $impressions, 'ctr' => $impressions ? $clicks / $impressions : 0, 'position' => $position];

                return Http::response(['rows' => match ($body['dimensions'] ?? []) {
                    [] => [$previous ? $row([], 80, 4000, 9.0) : $row([], 120, 5000, 7.5)],
                    ['date'] => [$row([$previous ? '2026-10-23' : '2026-11-20'], 6, 200, 8)],
                    ['query'] => [$row(['zee kafé'], 70, 900, 1.4), $row(['kanelbullar göteborg'], 20, 1500, 6.2)],
                    ['page'] => [$row(['https://zee.se/om-oss'], 50, 2000, 5.0), $row(['https://zee.se/gammal'], 1, 30, 30)],
                    ['page', 'query'] => [
                        $row(['https://zee.se/om-oss', 'kanelbullar göteborg'], 20, 1500, 6.2),
                        $row(['https://zee.se/om-oss', 'zee kafé'], 70, 900, 1.4),
                        $row(['https://zee.se/om-oss', 'sällsynt'], 0, 5, 9),
                    ],
                }]);
            },
        ]);
    }

    public function test_the_statistics_show_google_search(): void
    {
        $this->connect();
        $this->fakeGoogle();
        $about = Page::factory()->create(['title' => 'Om oss', 'slug' => 'om-oss', 'status' => Page::STATUS_PUBLISHED]);

        // Search Console alone is enough for the statistics page.
        $this->actingAs($this->admin)->get('/admin/analytics')->assertOk()
            ->assertSee('Google-sök')
            ->assertSee('120')
            ->assertSee('+50 %')
            ->assertSee('kanelbullar göteborg')
            ->assertSee(route('admin.pages.edit', $about), false)
            ->assertSee('Möjligheter')
            ->assertSee('/gammal');

        $this->assertSame(1, count(app(SearchConsoleReports::class, ['client' => SearchConsoleClient::fromSettings()])->overview(28)['opportunities']),
            'Shown often in position 4–20: one; the top result and the rare one are not opportunities.');

        // The period ends three days ago, as Search Console lags.
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'searchconsole.googleapis.com/webmasters/v3/sites/sc-domain%3Azee.se/searchAnalytics/query')
            && $request['endDate'] === '2026-12-17' && $request['startDate'] === '2026-11-20'
            && $request->hasHeader('Authorization', 'Bearer ya29.gsc'));
        Http::assertSent(fn (Request $request) => str_contains((string) $request->body(), 'webmasters.readonly') || ! str_contains($request->url(), 'token'));
    }

    public function test_the_editor_shows_a_pages_numbers_in_google(): void
    {
        $this->connect();
        $this->fakeGoogle();
        $about = Page::factory()->create(['title' => 'Om oss', 'slug' => 'om-oss', 'status' => Page::STATUS_PUBLISHED, 'published_at' => now()->subDay()]);

        $this->actingAs($this->admin)->get(route('admin.pages.edit', $about))->assertOk()
            ->assertSee('data-search-card="'.e(route('admin.analytics.search.page', ['url' => $about->url()])).'"', false);

        $this->actingAs($this->admin)->getJson(route('admin.analytics.search.page', ['url' => 'https://zee.se/om-oss']))->assertOk()
            ->assertJsonPath('totals.clicks.value', 120)
            ->assertJsonPath('queries.0.query', 'zee kafé');
        Http::assertSent(fn (Request $request) => ($request['dimensionFilterGroups'][0]['filters'][0]['expression'] ?? null) === 'https://zee.se/om-oss');

        // Not a page address: nothing is asked of Google.
        $this->actingAs($this->admin)->getJson(route('admin.analytics.search.page', ['url' => 'om-oss']))->assertStatus(422);
    }

    public function test_settings_and_errors(): void
    {
        $this->connect();
        $this->actingAs($this->admin)->put('/admin/settings', ['site_name' => 'Zee', 'site_mode' => 'dynamic', 'gsc_property' => 'https://zee.se'])->assertSessionHasNoErrors();
        $this->assertSame('https://zee.se/', Setting::get('gsc.property'));
        $this->actingAs($this->admin)->put('/admin/settings', ['site_name' => 'Zee', 'site_mode' => 'dynamic', 'gsc_property' => 'zee.se'])->assertSessionHasErrors('gsc_property');

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.gsc', 'expires_in' => 3599]),
            'searchconsole.googleapis.com/*' => Http::response(['error' => ['code' => 403, 'status' => 'PERMISSION_DENIED', 'message' => 'User does not have sufficient permission']], 403),
        ]);

        $this->actingAs($this->admin)->get('/admin/analytics')->assertOk()
            ->assertSee('Search Console svarade inte.')
            ->assertSee('reader@zee.iam.gserviceaccount.com har inte tillgång till https://zee.se/');
    }

    public function test_one_language_at_a_time(): void
    {
        Setting::put(['site.languages' => [
            ['code' => 'sv', 'name' => 'Svenska', 'prefix' => 'sv', 'published' => true],
            ['code' => 'en', 'name' => 'English', 'prefix' => 'en', 'published' => true],
        ]]);
        $this->connect();
        $this->fakeGoogle();

        $this->actingAs($this->admin)->get('/admin/analytics?locale=en')->assertOk();
        Http::assertSent(fn (Request $request) => ($request['dimensionFilterGroups'][0]['filters'][0] ?? null) === [
            'dimension' => 'page', 'operator' => 'includingRegex', 'expression' => '^'.preg_quote(url('/en')).'(/|$)',
        ]);

        $this->actingAs($this->admin)->get('/admin/analytics?locale=sv')->assertOk();
        Http::assertSent(fn (Request $request) => ($request['dimensionFilterGroups'][0]['filters'][0]['operator'] ?? null) === 'excludingRegex');
    }
}
