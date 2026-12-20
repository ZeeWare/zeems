<?php

namespace Tests\Feature;

use App\Api\Webhooks;
use App\Content\Presets;
use App\Models\AccessToken;
use App\Models\ApiKey;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Form;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class HeadlessApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Head Zee', 'site.locale' => 'en', 'static.auto_build' => false, 'api.enabled' => true]);
        ContentType::flushCache();
        Webhooks::reset();
    }

    private function page(string $title, string $slug, array $extra = []): Page
    {
        return Page::create($extra + [
            'title' => $title,
            'slug' => $slug,
            'status' => Page::STATUS_PUBLISHED,
            'blocks' => [
                ['id' => 'h', 'type' => 'heading', 'data' => ['level' => 2, 'text' => 'Hello']],
                ['id' => 't', 'type' => 'text', 'data' => ['markdown' => 'About **'.$title.'**.']],
            ],
        ]);
    }

    private function events(): ContentType
    {
        $type = ContentType::create(Presets::all()['event']);
        ContentType::flushCache();

        return $type;
    }

    private function event(ContentType $type, string $title, string $start, array $extra = []): Entry
    {
        return $type->entries()->create($extra + [
            'title' => $title,
            'slug' => Str::slug($title),
            'status' => Page::STATUS_PUBLISHED,
            'fields' => ['start' => $start, 'location' => 'Göteborg', 'price' => 150, 'currency' => 'SEK'],
            'blocks' => [['id' => 'a', 'type' => 'text', 'data' => ['markdown' => 'Welcome to '.$title.'.']]],
        ]);
    }

    public function test_the_api_is_off_until_turned_on(): void
    {
        Setting::put(['api.enabled' => false]);

        $this->getJson('/api/v1/pages')->assertNotFound()->assertJsonPath('error.code', 'not_enabled');

        Setting::put(['api.enabled' => true]);
        config(['zeems.api.enabled' => false]);
        $this->getJson('/api/v1/pages')->assertNotFound();

        config(['zeems.api.enabled' => true]);
        $this->getJson('/api/v1')->assertOk()->assertJsonPath('name', 'Head Zee')->assertJsonPath('api', 'v1');
        $this->getJson('/api/v1/nothing-here')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_pages_are_listed_and_read_with_blocks_html_and_seo(): void
    {
        $home = $this->page('Welcome', 'welcome', ['is_home' => true]);
        $about = $this->page('About us', 'about-us', ['meta_description' => 'Who we are.']);
        Page::factory()->draft()->create(['title' => 'Secret', 'slug' => 'secret']);

        $list = $this->getJson('/api/v1/pages')->assertOk();
        $list->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $home->id)
            ->assertJsonPath('data.0.path', '/')
            ->assertJsonPath('data.1.path', '/about-us')
            ->assertJsonPath('data.1.excerpt', 'Who we are.')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonMissingPath('data.0.html');

        $this->getJson('/api/v1/pages/'.$about->id)->assertOk()
            ->assertJsonPath('data.title', 'About us')
            ->assertJsonPath('data.blocks.0.type', 'heading')
            ->assertJsonPath('data.seo.title', 'About us – Head Zee')
            ->assertJsonPath('data.seo.description', 'Who we are.')
            ->assertJsonPath('data.seo.json_ld.0.@type', 'WebPage')
            ->assertJson(fn ($json) => $json->where('data.html', fn ($html) => str_contains($html, '<h2 id="hello">Hello</h2>') && str_contains($html, '<strong>About us</strong>'))->etc());

        $this->getJson('/api/v1/pages/'.$about->id.'?html=0')->assertOk()->assertJsonMissingPath('data.html');

        $secret = Page::query()->where('slug', 'secret')->sole();
        $this->getJson('/api/v1/pages/'.$secret->id)->assertNotFound();
    }

    public function test_answers_are_cached_with_an_etag(): void
    {
        $this->page('About us', 'about-us');

        $first = $this->getJson('/api/v1/pages')->assertOk()->assertHeader('Cache-Control');
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->assertStringContainsString('public', $first->headers->get('Cache-Control'));

        $this->getJson('/api/v1/pages', ['If-None-Match' => $etag])->assertStatus(304)->assertNoContent(304);

        $this->page('Contact', 'contact');
        $this->getJson('/api/v1/pages', ['If-None-Match' => $etag])->assertOk();
    }

    public function test_keys_when_the_api_is_not_public(): void
    {
        Setting::put(['api.public' => false]);
        $this->page('About us', 'about-us');

        $this->getJson('/api/v1/pages')->assertUnauthorized()->assertJsonPath('error.code', 'key_required');
        $this->getJson('/api/v1/pages', ['Authorization' => 'Bearer zapi_wrong'])->assertUnauthorized()->assertJsonPath('error.code', 'invalid_key');

        ['plain' => $plain, 'key' => $key] = ApiKey::issue('Nuxt');
        $this->getJson('/api/v1/pages', ['Authorization' => 'Bearer '.$plain])->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/pages?key='.$plain)->assertOk();
        $this->assertNotNull($key->refresh()->last_used_at);

        $key->delete();
        $this->getJson('/api/v1/pages', ['Authorization' => 'Bearer '.$plain])->assertUnauthorized();
    }

    public function test_editors_preview_drafts_with_their_personal_token(): void
    {
        $draft = Page::factory()->draft()->create(['title' => 'Coming soon', 'slug' => 'coming-soon']);
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR]);
        $author = User::factory()->create(['role' => User::ROLE_AUTHOR]);
        ['plain' => $editorToken] = AccessToken::issue($editor, 'Preview');
        ['plain' => $authorToken] = AccessToken::issue($author, 'Preview');

        $this->getJson('/api/v1/pages/'.$draft->id, ['Authorization' => 'Bearer '.$editorToken])->assertNotFound();
        $this->getJson('/api/v1/pages/'.$draft->id.'?preview=1', ['Authorization' => 'Bearer '.$authorToken])->assertNotFound();

        $this->getJson('/api/v1/pages/'.$draft->id.'?preview=1', ['Authorization' => 'Bearer '.$editorToken])->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertHeader('Cache-Control', 'no-cache, private');
        $this->getJson('/api/v1/route?path=/coming-soon&preview=1', ['Authorization' => 'Bearer '.$editorToken])->assertOk()
            ->assertJsonPath('type', 'page');
    }

    public function test_content_types_and_entries_with_filters(): void
    {
        $type = $this->events();
        $concert = $this->event($type, 'Spring concert', '2027-04-01T19:00');
        $this->event($type, 'Summer talk', '2027-06-01T18:00', ['fields' => ['start' => '2027-06-01T18:00', 'location' => 'Malmö', 'price' => 0, 'currency' => 'SEK']]);
        $this->event($type, 'Draft event', '2027-07-01T18:00', ['status' => Page::STATUS_DRAFT]);

        $this->getJson('/api/v1/content-types')->assertOk()
            ->assertJsonPath('data.0.handle', 'event')
            ->assertJsonPath('data.0.path', '/events')
            ->assertJson(fn ($json) => $json->where('data.0.fields', fn ($fields) => collect($fields)->contains('key', 'start'))->etc());

        $this->getJson('/api/v1/content/event')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Spring concert')
            ->assertJsonPath('data.0.content_type', 'event')
            ->assertJsonPath('data.0.fields.location', 'Göteborg');

        $this->getJson('/api/v1/content/event?filter[location]=Malmö')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Summer talk');
        $this->getJson('/api/v1/content/event?filter[nope]=1')->assertStatus(422)->assertJsonPath('error.code', 'bad_filter');

        $this->getJson('/api/v1/content/event/spring-concert')->assertOk()
            ->assertJsonPath('data.id', $concert->id)
            ->assertJsonPath('data.path', '/events/spring-concert')
            ->assertJsonPath('data.seo.json_ld.0.@type', 'Event')
            ->assertJson(fn ($json) => $json->where('data.html', fn ($html) => str_contains($html, 'Welcome to Spring concert.'))->etc());
        $this->getJson('/api/v1/content/event/'.$concert->id)->assertOk()->assertJsonPath('data.slug', 'spring-concert');
        $this->getJson('/api/v1/content/event/draft-event')->assertNotFound();
        $this->getJson('/api/v1/content/nope')->assertNotFound();

        $this->getJson('/api/v1/content/event?per_page=1')->assertOk()
            ->assertJsonPath('meta.last_page', 2)
            ->assertJson(fn ($json) => $json->where('links.next', fn ($next) => str_contains($next, '/api/v1/content/event?') && str_contains($next, 'page=2'))->etc());
    }

    public function test_the_router_resolves_any_address_on_the_site(): void
    {
        $type = $this->events();
        $this->event($type, 'Spring concert', '2027-04-01T19:00');
        $this->page('Welcome', 'welcome', ['is_home' => true]);
        $this->page('About us', 'about-us');
        Redirect::create(['from_path' => '/old-about', 'to_path' => '/about-us', 'status_code' => 301]);

        $this->getJson('/api/v1/route?path=/')->assertOk()->assertJsonPath('type', 'page')->assertJsonPath('data.is_home', true);
        $this->getJson('/api/v1/route?path=/about-us')->assertOk()->assertJsonPath('type', 'page')->assertJsonPath('data.slug', 'about-us');
        $this->getJson('/api/v1/route?path=/events/spring-concert')->assertOk()->assertJsonPath('type', 'entry')->assertJsonPath('data.title', 'Spring concert');
        $this->getJson('/api/v1/route?path=/events')->assertOk()
            ->assertJsonPath('type', 'archive')
            ->assertJsonPath('data.content_type.handle', 'event')
            ->assertJsonPath('data.entries.0.title', 'Spring concert')
            ->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/route?path=/old-about')->assertOk()->assertJsonPath('type', 'redirect')->assertJsonPath('data.to', '/about-us');
        $this->getJson('/api/v1/route?path=/missing')->assertNotFound();
    }

    public function test_languages_and_translations(): void
    {
        Setting::put(['site.languages' => [
            ['code' => 'en', 'name' => 'English', 'region' => 'en-GB', 'prefix' => 'en', 'published' => true],
            ['code' => 'sv', 'name' => 'Svenska', 'region' => 'sv-SE', 'prefix' => 'sv', 'published' => true],
            ['code' => 'de', 'name' => 'Deutsch', 'region' => 'de-DE', 'prefix' => 'de', 'published' => false],
        ]]);
        $about = $this->page('About us', 'about-us', ['locale' => 'en']);
        $om = $about->newTranslation('sv');
        $om->fill(['title' => 'Om oss', 'slug' => 'om-oss', 'status' => Page::STATUS_PUBLISHED])->save();

        $this->getJson('/api/v1/site')->assertOk()
            ->assertJsonCount(2, 'data.languages')
            ->assertJsonPath('data.languages.1.code', 'sv')
            ->assertJsonPath('data.languages.1.prefix', '/sv');

        $this->getJson('/api/v1/pages?lang=sv')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Om oss');
        $this->getJson('/api/v1/pages?lang=de')->assertNotFound()->assertJsonPath('error.code', 'unknown_language');

        $this->getJson('/api/v1/pages/'.$about->id)->assertOk()
            ->assertJsonPath('data.translations.sv.path', '/sv/om-oss')
            ->assertJson(fn ($json) => $json->where('data.seo.alternates', fn ($alternates) => collect($alternates)->contains('hreflang', 'sv-SE'))->etc());

        $this->getJson('/api/v1/route?path=/sv/om-oss')->assertOk()->assertJsonPath('data.title', 'Om oss')->assertJsonPath('data.locale', 'sv');
    }

    public function test_links_point_at_the_front_end_and_media_at_zeems(): void
    {
        Setting::put(['site.url' => 'https://cms.example.com', 'api.site_url' => 'https://www.example.com/']);
        Setting::put(['api.site_url' => 'https://www.example.com']);
        $media = Media::create(['path' => '2026/12/hall.jpg', 'original_name' => 'hall.jpg', 'mime_type' => 'image/jpeg', 'size' => 1000, 'width' => 800, 'height' => 600, 'alt' => 'The hall']);
        $about = $this->page('About us', 'about-us', ['og_image' => '/media/2026/12/hall.jpg', 'blocks' => [
            ['id' => 'i', 'type' => 'text', 'data' => ['markdown' => '![](/media/2026/12/hall.jpg) and [a link](/contact)']],
        ]]);

        $page = $this->getJson('/api/v1/pages/'.$about->id)->assertOk();
        $page->assertJsonPath('data.url', 'https://www.example.com/about-us')
            ->assertJsonPath('data.seo.canonical', 'https://www.example.com/about-us')
            ->assertJsonPath('data.image', 'https://cms.example.com/media/2026/12/hall.jpg')
            ->assertJsonPath('data.seo.image', 'https://cms.example.com/media/2026/12/hall.jpg');
        $this->assertStringContainsString('https://cms.example.com/media/2026/12/hall.jpg', $page->json('data.html'));
        $this->assertStringNotContainsString('www.example.com/media', $page->json('data.html'));

        $this->getJson('/api/v1/media/'.$media->id)->assertOk()
            ->assertJsonPath('data.url', 'https://cms.example.com/media/2026/12/hall.jpg')
            ->assertJsonPath('data.alt', 'The hall');

        $this->getJson('/api/v1/pages?per_page=1')->assertOk()->assertJsonPath('links.next', null);
        $this->getJson('/api')->assertNotFound();
    }

    public function test_cors_for_browsers(): void
    {
        $this->page('About us', 'about-us');

        $this->getJson('/api/v1/pages', ['Origin' => 'https://anywhere.example'])->assertOk()->assertHeader('Access-Control-Allow-Origin', '*');

        Setting::put(['api.origins' => ['https://www.example.com']]);
        $this->getJson('/api/v1/pages', ['Origin' => 'https://www.example.com'])->assertOk()->assertHeader('Access-Control-Allow-Origin', 'https://www.example.com');
        $this->getJson('/api/v1/pages', ['Origin' => 'https://anywhere.example'])->assertOk()->assertHeaderMissing('Access-Control-Allow-Origin');

        $this->call('OPTIONS', '/api/v1/pages', [], [], [], ['HTTP_ORIGIN' => 'https://www.example.com', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET'])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://www.example.com')
            ->assertHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type, Accept, If-None-Match');
    }

    public function test_navigation_search_and_forms(): void
    {
        $type = $this->events();
        $this->event($type, 'Jazz night', '2027-04-01T19:00');
        $this->page('Welcome', 'welcome', ['is_home' => true]);
        $this->page('Jazz history', 'jazz-history');
        Form::create(['name' => 'Contact', 'handle' => 'contact', 'fields' => [['key' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true]]]);

        $this->getJson('/api/v1/navigation')->assertOk()
            ->assertJsonPath('data.0.path', '/')
            ->assertJson(fn ($json) => $json->where('data', fn ($items) => collect($items)->contains('path', '/events'))->etc());

        $this->getJson('/api/v1/search?q=jazz')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/search?q=j')->assertStatus(422);

        $this->getJson('/api/v1/forms/contact')->assertOk()
            ->assertJsonPath('data.fields.0.key', 'email')
            ->assertJsonPath('data.fields.0.schema.format', 'email')
            ->assertJson(fn ($json) => $json->where('data.action', fn ($action) => str_ends_with($action, '/zeems/forms/contact'))->etc());

        $this->postJson('/api/v1/forms/contact', ['email' => 'nope'])->assertStatus(422)->assertJsonPath('errors.email', 'Please enter an e-mail address, like name@example.com.');
        $this->postJson('/api/v1/forms/contact', ['email' => 'reader@example.com'])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(1, Form::query()->sole()->submissions()->count());
    }

    public function test_the_openapi_description_has_the_content_types(): void
    {
        $this->events();

        $this->getJson('/api/v1/openapi.json')->assertOk()
            ->assertJsonPath('openapi', '3.1.0')
            ->assertJsonPath('components.schemas.Entry_event.description', 'Events')
            ->assertJson(fn ($json) => $json->has('paths./content/{handle}')->has('components.schemas.Entry_event.allOf.1.properties.fields.properties.start')->etc());
    }

    public function test_webhooks_tell_front_ends_what_changed(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
        Setting::put(['api.webhooks' => ['https://hooks.example.com/build'], 'api.webhook_secret' => 'shh']);

        $page = $this->page('About us', 'about-us');
        Page::factory()->draft()->create(['slug' => 'draft']); // Not a change anyone sees.
        Webhooks::send();

        Http::assertSentCount(1);
        Http::assertSent(function ($request) use ($page) {
            $body = $request->body();

            return $request->url() === 'https://hooks.example.com/build'
                && $request->header('X-ZeeMS-Signature')[0] === 'sha256='.hash_hmac('sha256', $body, 'shh')
                && $request['event'] === 'content.changed'
                && count($request['changes']) === 1
                && $request['changes'][0] === ['type' => 'page', 'id' => $page->id, 'locale' => 'en', 'path' => '/about-us', 'published' => true, 'action' => 'created'];
        });

        // Nothing is sent while the API is off.
        Setting::put(['api.enabled' => false]);
        $page->update(['title' => 'About']);
        Webhooks::send();
        Http::assertSentCount(1);
    }

    public function test_administrators_manage_the_api_in_the_admin(): void
    {
        $admin = User::factory()->create();
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR]);

        $this->actingAs($editor)->get('/admin/api')->assertForbidden();
        $this->actingAs($admin)->get('/admin/api')->assertOk()->assertSee('Headless API');

        $this->actingAs($admin)->put('/admin/api', [
            'enabled' => '1', 'public' => '0',
            'site_url' => 'https://www.example.com/',
            'origins' => "https://www.example.com\nhttps://preview.example.com/path",
            'webhooks' => 'https://api.netlify.com/build_hooks/abc',
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/api');

        $this->assertTrue(Setting::get('api.enabled'));
        $this->assertFalse(Setting::get('api.public'));
        $this->assertSame('https://www.example.com', Setting::get('api.site_url'));
        $this->assertSame(['https://www.example.com', 'https://preview.example.com'], Setting::get('api.origins'));
        $this->assertSame(['https://api.netlify.com/build_hooks/abc'], Setting::get('api.webhooks'));
        $this->assertSame(40, strlen((string) Setting::get('api.webhook_secret')));

        $this->actingAs($admin)->put('/admin/api', ['origins' => 'not a url'])->assertSessionHasErrors('origins');

        $response = $this->actingAs($admin)->post('/admin/api/keys', ['key_name' => 'Nuxt site'])->assertRedirect();
        $plain = session('new_key');
        $this->assertStringStartsWith('zapi_', $plain);
        $this->actingAs($admin)->get('/admin/api')->assertSee('Nuxt site')->assertSee($plain);

        $key = ApiKey::query()->sole();
        $this->assertSame($admin->id, $key->created_by);
        $this->actingAs($admin)->delete('/admin/api/keys/'.$key->id)->assertRedirect();
        $this->assertSame(0, ApiKey::query()->count());
    }
}
