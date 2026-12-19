<?php

namespace Tests\Feature;

use App\Analytics\DateRange;
use App\Analytics\Ga4Client;
use App\Analytics\LineChart;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        $this->user = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Http::preventStrayRequests();
    }

    /** A real RSA key in a service account JSON file, like the one from Google Cloud. */
    private function serviceAccountJson(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $this->publicKey = openssl_pkey_get_details($key)['key'];

        return json_encode([
            'type' => 'service_account',
            'project_id' => 'zeems-test',
            'private_key_id' => 'abc',
            'private_key' => $pem,
            'client_email' => 'zeems-reader@zeems-test.iam.gserviceaccount.com',
            'token_uri' => 'https://evil.example/token',
        ]);
    }

    private function connect(): void
    {
        Setting::put([
            'ga4.measurement_id' => 'G-TEST1234',
            'ga4.property_id' => '123456789',
            'ga4.credentials' => Crypt::encryptString($this->serviceAccountJson()),
        ]);
    }

    private static function report(array $dimensions, array $metrics, array $rows, array $extra = []): array
    {
        return $extra + [
            'dimensionHeaders' => array_map(fn ($n) => ['name' => $n], $dimensions),
            'metricHeaders' => array_map(fn ($n) => ['name' => $n, 'type' => 'TYPE_INTEGER'], $metrics),
            'rows' => array_map(fn ($row) => [
                'dimensionValues' => array_map(fn ($v) => ['value' => (string) $v], array_slice($row, 0, count($row) - count($metrics))),
                'metricValues' => array_map(fn ($v) => ['value' => (string) $v], array_slice($row, count($row) - count($metrics))),
            ], $rows),
        ];
    }

    /** Answers from the Data API, shaped like the real ones. */
    private function fakeGoogle(): void
    {
        $metrics = ['activeUsers', 'sessions', 'screenPageViews', 'engagementRate', 'userEngagementDuration', 'keyEvents'];

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3599, 'token_type' => 'Bearer']),
            'analyticsdata.googleapis.com/*:runRealtimeReport' => Http::response(
                self::report(['unifiedScreenName'], ['activeUsers'], [['Om oss – Zee', 3], ['Hem', 2]], ['totals' => [['metricValues' => [['value' => '5']]]]]),
            ),
            'analyticsdata.googleapis.com/*:batchRunReports' => Http::sequence()
                ->push(['reports' => [
                    // Two date ranges: the API adds a dateRange value to each row.
                    self::report([], $metrics, [['current', 1200, 1500, 4100, 0.634, 90000, 25], ['previous', 1000, 1300, 3600, 0.6, 70000, 0]]),
                    self::report(['nthDay'], ['activeUsers'], [['0000', 'current', 40], ['0001', 'current', 55], ['0000', 'previous', 30]]),
                    self::report(['pagePath'], ['screenPageViews', 'activeUsers', 'userEngagementDuration'], [['/', 2000, 800, 48000], ['/om-oss/', 900, 300, 30000], ['/gone', 10, 5, 50]]),
                    self::report(['sessionDefaultChannelGroup'], ['sessions'], [['Organic Search', 700], ['Direct', 500]]),
                    self::report(['deviceCategory'], ['activeUsers'], [['mobile', 800], ['desktop', 400]]),
                ]])
                ->push(['reports' => [
                    self::report(['country'], ['activeUsers'], [['Sweden', 1000], ['Norway', 120]]),
                    self::report(['linkText', 'linkUrl'], ['eventCount'], [['Boka tid', 'https://zee.test/boka', 42]]),
                    self::report(['eventName'], ['eventCount', 'keyEvents'], [['page_view', 4100, 0], ['cta_click', 42, 25]]),
                ]]),
        ]);
    }

    public function test_statistics_per_language(): void
    {
        $this->connect();
        Setting::put(['site.locale' => 'sv', 'site.languages' => [
            ['code' => 'sv', 'name' => 'Svenska', 'prefix' => 'sv', 'published' => true],
            ['code' => 'en', 'name' => 'English', 'prefix' => 'en', 'published' => true],
        ]]);
        $metrics = ['activeUsers', 'sessions', 'screenPageViews', 'engagementRate', 'userEngagementDuration', 'keyEvents'];
        $first = ['reports' => [
            self::report([], $metrics, [['current', 10, 10, 10, 0.5, 100, 0]]),
            self::report(['nthDay'], ['activeUsers'], [['0000', 'current', 4]]),
            self::report(['pagePath'], ['screenPageViews', 'activeUsers', 'userEngagementDuration'], [['/en/about-us', 5, 2, 10]]),
            self::report(['sessionDefaultChannelGroup'], ['sessions'], []),
            self::report(['deviceCategory'], ['activeUsers'], []),
        ]];
        $second = ['reports' => [
            self::report(['country'], ['activeUsers'], []),
            self::report(['linkText', 'linkUrl'], ['eventCount'], []),
            self::report(['eventName'], ['eventCount', 'keyEvents'], []),
            self::report(['pagePath'], ['screenPageViews', 'activeUsers'], [['/', 300, 100], ['/om-oss', 200, 80], ['/en', 120, 50], ['/en/about-us', 30, 10]]),
        ]];
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3599, 'token_type' => 'Bearer']),
            'analyticsdata.googleapis.com/*:batchRunReports' => Http::sequence()->push($first)->push($second)->push($first)->push($second),
        ]);
        Page::factory()->create(['title' => 'About us', 'slug' => 'about-us', 'locale' => 'en']);

        $this->actingAs($this->user)->get('/admin/analytics')->assertOk()
            ->assertSee('Sidvisningar per språk')
            ->assertSeeInOrder(['Svenska', '500', 'English', '150']);

        $this->actingAs($this->user)->get('/admin/analytics?locale=en')->assertOk()->assertSee('About us');

        // The English statistics only count pages under /en.
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), ':batchRunReports')
            && str_contains(json_encode($request->data()), '"BEGINS_WITH","value":"\\/en\\/"'));
    }

    public function test_without_a_connection_the_page_explains_how_to_set_it_up(): void
    {
        $this->actingAs($this->user)->get('/admin/analytics')
            ->assertOk()
            ->assertSee('Google Analytics Data API')
            ->assertSee('Viewer');

        $this->actingAs($this->user)->get('/admin')->assertOk()->assertSee('–');
        Http::assertNothingSent();
    }

    public function test_the_statistics_page_shows_the_numbers_from_google(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-19 12:00'));
        $this->connect();
        $this->fakeGoogle();
        Page::factory()->create(['title' => 'Om oss', 'slug' => 'om-oss']);
        Page::factory()->create(['title' => 'Hem', 'slug' => 'hem', 'is_home' => true]);

        $response = $this->actingAs($this->user)->get('/admin/analytics')->assertOk();

        $response->assertSeeInOrder(['Users', '1,200', '+20 %', 'Sessions', '1,500', 'Engagement rate', '63.4 %', 'Engagement time per user', '1 min 15 s', 'Key events', '25'], false)
            ->assertSee('Om oss')
            ->assertSee('/om-oss/')
            ->assertSee('/gone')
            ->assertSee('Organic Search')
            ->assertSee('Boka tid')
            ->assertSee('Sweden')
            ->assertSee('<svg viewBox="0 0 720 220"', false);

        // The token request is a JWT signed with the service account's key, sent to Google only.
        Http::assertSent(function (Request $request) {
            if ($request->url() !== Ga4Client::TOKEN_URL) {
                return false;
            }

            [$header, $claims, $signature] = explode('.', $request['assertion']);
            $decode = fn ($part) => base64_decode(strtr($part, '-_', '+/'));
            $claims = json_decode($decode($claims), true);

            return openssl_verify("$header.".explode('.', $request['assertion'])[1], $decode($signature), $this->publicKey, OPENSSL_ALGO_SHA256) === 1
                && $claims['iss'] === 'zeems-reader@zeems-test.iam.gserviceaccount.com'
                && $claims['scope'] === Ga4Client::SCOPE;
        });

        // The reports ask for the last 28 full days, compared with the 28 before.
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'properties/123456789:batchRunReports')
            && $request->hasHeader('Authorization', 'Bearer ya29.test')
            && $request['requests'][0]['dateRanges'] === [
                ['startDate' => '2026-11-21', 'endDate' => '2026-12-18', 'name' => 'current'],
                ['startDate' => '2026-10-24', 'endDate' => '2026-11-20', 'name' => 'previous'],
            ]);

        // Cached: a second visit sends nothing.
        Http::fake(fn () => throw new \RuntimeException('no requests expected'));
        $this->actingAs($this->user)->get('/admin/analytics')->assertOk()->assertSee('1,200');
        $this->actingAs($this->user)->get('/admin')->assertOk()->assertSee('1,200')->assertSee('63.4 %');
    }

    public function test_swedish_numbers_and_names(): void
    {
        Setting::put(['site.locale' => 'sv']);
        $this->connect();
        $this->fakeGoogle();

        $this->actingAs($this->user)->get('/admin/analytics')->assertOk()
            ->assertSee('1 200')
            ->assertSee('63,4 %')
            ->assertSee('Organisk sökning')
            ->assertSee('Mobil');
    }

    public function test_realtime_users(): void
    {
        $this->connect();
        $this->fakeGoogle();

        $this->actingAs($this->user)->getJson('/admin/analytics/realtime')
            ->assertOk()
            ->assertJson(['users' => 5, 'pages' => [['name' => 'Om oss – Zee', 'users' => 3], ['name' => 'Hem', 'users' => 2]]]);
    }

    public function test_google_errors_are_explained_and_remembered_for_a_while(): void
    {
        $this->connect();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3599]),
            'analyticsdata.googleapis.com/*' => Http::response(['error' => [
                'code' => 403, 'status' => 'PERMISSION_DENIED',
                'message' => 'User does not have sufficient permissions for this property.',
            ]], 403),
        ]);

        $this->actingAs($this->user)->get('/admin/analytics')->assertOk()
            ->assertSee('Add zeems-reader@zeems-test.iam.gserviceaccount.com as a Viewer');
        $this->actingAs($this->user)->get('/admin')->assertOk()->assertSee('as a Viewer');

        Http::assertSentCount(2); // One token, one report: the dashboard reused the error.

        // Refreshing tries again.
        $this->actingAs($this->user)->post('/admin/analytics/refresh', ['days' => 7])->assertRedirect('/admin/analytics?days=7');
    }

    public function test_a_rejected_key_is_explained(): void
    {
        $this->connect();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Invalid JWT Signature.'], 400),
        ]);
        $this->actingAs($this->user)->get('/admin/analytics')->assertSee('Google did not accept the key');
    }

    public function test_a_disabled_api_is_explained(): void
    {
        $this->connect();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.other', 'expires_in' => 3599]),
            'analyticsdata.googleapis.com/*' => Http::response(['error' => [
                'code' => 403, 'status' => 'PERMISSION_DENIED',
                'message' => 'Google Analytics Data API has not been used in project 123 before or it is disabled.',
                'details' => [['@type' => 'type.googleapis.com/google.rpc.ErrorInfo', 'reason' => 'SERVICE_DISABLED']],
            ]], 403),
        ]);
        $this->actingAs($this->user)->get('/admin/analytics')->assertSee('Data API is not enabled');
    }

    public function test_settings_store_the_key_encrypted_and_check_it(): void
    {
        $base = ['site_name' => 'Zee', 'theme' => 'zee-starter', 'site_mode' => 'dynamic'];

        $this->actingAs($this->user)->put('/admin/settings', $base + ['ga4_property_id' => 'G-ABC', 'ga4_credentials' => '{"type":"authorized_user"}'])
            ->assertSessionHasErrors(['ga4_property_id', 'ga4_credentials']);

        $json = $this->serviceAccountJson();
        $this->actingAs($this->user)->put('/admin/settings', $base + ['ga4_property_id' => 'properties/123456789', 'ga4_credentials' => $json])
            ->assertSessionHasNoErrors();

        $this->assertSame('123456789', Setting::get('ga4.property_id'));
        $this->assertStringNotContainsString('PRIVATE KEY', (string) \DB::table('settings')->where('key', 'ga4.credentials')->value('value'));
        $this->assertSame($json, Crypt::decryptString(Setting::get('ga4.credentials')));

        // The key is never shown again, only who it belongs to.
        $this->actingAs($this->user)->get('/admin/settings')->assertOk()
            ->assertSee('Connected as zeems-reader@zeems-test.iam.gserviceaccount.com')
            ->assertDontSee('PRIVATE KEY');

        // Saving without a new key keeps it; the checkbox removes it.
        $this->actingAs($this->user)->put('/admin/settings', $base + ['ga4_property_id' => '123456789']);
        $this->assertNotNull(Setting::get('ga4.credentials'));
        $this->actingAs($this->user)->put('/admin/settings', $base + ['ga4_property_id' => '123456789', 'ga4_remove_credentials' => '1']);
        $this->assertNull(Setting::get('ga4.credentials'));
    }

    public function test_date_ranges_and_chart_geometry(): void
    {
        $range = new DateRange(7, CarbonImmutable::parse('2026-03-10'));
        $this->assertSame(['2026-03-03', '2026-03-09'], [$range->start->toDateString(), $range->end->toDateString()]);
        $this->assertSame(['2026-02-24', '2026-03-02'], [$range->previousStart->toDateString(), $range->previousEnd->toDateString()]);
        $this->assertSame(28, DateRange::fromInput('13')->days);

        $chart = new LineChart([
            ['date' => '2026-03-03', 'previous_date' => '2026-02-24', 'users' => 0, 'previous' => 130],
            ['date' => '2026-03-04', 'previous_date' => '2026-02-25', 'users' => 180, 'previous' => 0],
        ]);
        $this->assertSame(200.0, $chart->max);
        $this->assertSame(['0', '50', '100', '150', '200'], array_column($chart->yTicks(), 'label'));
        $this->assertSame($chart->baseline(), $chart->y(0));
        $this->assertStringStartsWith('M44 192 L708', $chart->path('users'));
    }
}
