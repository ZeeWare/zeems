<?php

namespace Tests\Feature;

use App\Mcp\Registry;
use App\Models\AccessToken;
use App\Models\AiActivity;
use App\Models\ContentType;
use App\Models\Media;
use App\Models\Page;
use App\Models\Proposal;
use App\Models\Redirect;
use App\Models\Setting;
use App\Models\StoreRequest;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Store\Signature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class McpTest extends TestCase
{
    use RefreshDatabase;

    /** A 1×1 PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'MCP Zee', 'site.locale' => 'en', 'static.auto_build' => false]);
        $this->app->forgetInstance(Registry::class);
    }

    private function token(?User $user = null): string
    {
        return AccessToken::issue($user ?? User::factory()->create(), 'Test')['plain'];
    }

    private function rpc(string $token, string $method, array $params = [], int $id = 1): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => (object) $params]);
    }

    /** Call a tool; returns [result data, isError]. */
    private function callTool(string $token, string $tool, array $arguments = []): array
    {
        $result = $this->rpc($token, 'tools/call', ['name' => $tool, 'arguments' => (object) $arguments])->assertOk()->json('result');
        $text = $result['content'][0]['text'];

        return [json_decode($text, true) ?? $text, $result['isError']];
    }

    private function ok(string $token, string $tool, array $arguments = []): mixed
    {
        [$data, $error] = $this->callTool($token, $tool, $arguments);
        $this->assertFalse($error, "$tool failed: ".json_encode($data));

        return $data;
    }

    private function fails(string $token, string $tool, array $arguments = []): mixed
    {
        [$data, $error] = $this->callTool($token, $tool, $arguments);
        $this->assertTrue($error, "$tool should have failed: ".json_encode($data));

        return $data;
    }

    private function toolNames(string $token): array
    {
        return array_column($this->rpc($token, 'tools/list')->json('result.tools'), 'name');
    }

    public function test_the_server_needs_a_valid_token(): void
    {
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer realm="ZeeMS", error="invalid_token"');

        $this->rpc('zeems_wrong', 'ping')->assertUnauthorized();

        $issued = AccessToken::issue(User::factory()->create(), 'Old', now()->subDay());
        $this->rpc($issued['plain'], 'ping')->assertUnauthorized();

        $issued['token']->update(['expires_at' => now()->addDay()]);
        $this->rpc($issued['plain'], 'ping')->assertOk()->assertJson(['jsonrpc' => '2.0', 'id' => 1, 'result' => []]);
        $this->assertNotNull($issued['token']->fresh()->last_used_at);
        $this->assertNotSame($issued['plain'], $issued['token']->fresh()->token_hash);

        config(['zeems.mcp.enabled' => false]);
        $this->rpc($issued['plain'], 'ping')->assertNotFound();
    }

    public function test_the_protocol(): void
    {
        $token = $this->token();

        $this->rpc($token, 'initialize', ['protocolVersion' => '2025-03-26', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']])
            ->assertOk()
            ->assertHeader('Mcp-Session-Id')
            ->assertJsonPath('result.protocolVersion', '2025-03-26')
            ->assertJsonPath('result.serverInfo.name', 'zeems')
            ->assertJsonPath('result.serverInfo.title', 'ZeeMS – MCP Zee')
            ->assertJsonStructure(['result' => ['capabilities' => ['tools', 'resources', 'prompts'], 'instructions']]);
        $this->rpc($token, 'initialize', ['protocolVersion' => '1999-01-01'])->assertJsonPath('result.protocolVersion', '2025-06-18');

        $auth = ['Authorization' => 'Bearer '.$token];
        $this->withHeaders($auth)->postJson('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
        $this->withHeaders($auth)->get('/mcp')->assertStatus(405)->assertHeader('Allow', 'POST');
        $this->withHeaders($auth)->call('POST', '/mcp', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'CONTENT_TYPE' => 'application/json'], '{nope')
            ->assertOk()->assertJsonPath('error.code', -32700);
        $this->rpc($token, 'nope/nothing')->assertJsonPath('error.code', -32601);
        $this->rpc($token, 'tools/call', ['name' => 'no_such_tool'])->assertJsonPath('error.code', -32602);
        $this->withHeaders($auth + ['Origin' => 'https://evil.example'])->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertForbidden();
        $this->flushHeaders();
        $this->withHeaders($auth + ['MCP-Protocol-Version' => '1999-01-01'])->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertStatus(400);

        // A batch: answers for requests, none for notifications.
        $this->flushHeaders();
        $this->withHeaders($auth)->postJson('/mcp', [
            ['jsonrpc' => '2.0', 'id' => 'a', 'method' => 'ping'],
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            ['jsonrpc' => '2.0', 'id' => 'b', 'method' => 'tools/list'],
        ])->assertOk()->assertJsonCount(2)->assertJsonPath('0.id', 'a')->assertJsonPath('1.id', 'b');
    }

    public function test_each_role_gets_the_tools_it_may_use(): void
    {
        $analyst = $this->toolNames($this->token(User::factory()->analyst()->create()));
        $author = $this->toolNames($this->token(User::factory()->author()->create()));
        $editor = $this->toolNames($this->token(User::factory()->editor()->create()));
        $admin = $this->toolNames($this->token());

        $this->assertContains('analytics_report', $analyst);
        $this->assertContains('seo_report', $analyst);
        $this->assertNotContains('create_page', $analyst);

        $this->assertContains('create_page', $author);
        $this->assertContains('upload_media', $author);
        $this->assertNotContains('create_redirect', $author);
        $this->assertNotContains('list_users', $author);

        $this->assertContains('create_redirect', $editor);
        $this->assertContains('build_site', $editor);
        $this->assertNotContains('update_settings', $editor);
        $this->assertNotContains('search_store', $editor);

        foreach (['list_users', 'update_settings', 'enable_plugin', 'activate_theme', 'search_store', 'request_from_store'] as $tool) {
            $this->assertContains($tool, $admin);
        }

        $tools = collect($this->rpc($this->token(), 'tools/list')->json('result.tools'))->keyBy('name');
        $this->assertTrue($tools['list_pages']['annotations']['readOnlyHint']);
        $this->assertTrue($tools['delete_page']['annotations']['destructiveHint']);
        $this->assertSame(['title'], $tools['create_page']['inputSchema']['required']);
        $this->assertFalse($tools['create_page']['inputSchema']['additionalProperties']);
        // No "required": null, which clients reject.
        $this->assertArrayNotHasKey('required', $tools['list_pages']['inputSchema']);

        // A tool the role may not use is refused, and the refusal logged.
        $token = $this->token(User::factory()->author()->create());
        $this->assertSame('The role Author cannot use list_users.', $this->fails($token, 'list_users'));
        $this->assertDatabaseHas('ai_activity', ['tool' => 'list_users', 'outcome' => 'denied']);
    }

    public function test_writing_pages_as_an_editor(): void
    {
        $editor = User::factory()->editor()->create();
        $token = $this->token($editor);
        Setting::put(['ai.review_published' => false]);

        $page = $this->ok($token, 'create_page', ['title' => 'About us', 'markdown' => "## Who we are\n\nA small team.", 'meta_description' => 'Who we are.'])['page'];
        $this->assertSame('/about-us', $page['path']);
        $this->assertSame('draft', $page['status']);
        $this->assertSame('text', $page['blocks'][0]['type']);
        $this->assertSame($editor->id, Page::find($page['id'])->author_id);

        $this->assertSame('About us', $this->ok($token, 'get_page', ['path' => '/about-us'])['title']);

        $updated = $this->ok($token, 'update_page', ['id' => $page['id'], 'blocks' => [
            ['type' => 'heading', 'data' => ['text' => 'Hello', 'level' => 2]],
            ['type' => 'text', 'data' => ['markdown' => 'World']],
        ], 'status' => 'published'])['page'];
        $this->assertSame('published', $updated['status']);
        $this->assertSame('About us', $updated['title']);
        $this->assertSame('Who we are.', $updated['meta_description']);
        $this->get('/about-us')->assertSee('Hello')->assertSee('World');

        // Invalid input is explained, field by field.
        $error = $this->fails($token, 'update_page', ['id' => $page['id'], 'slug' => 'admin']);
        $this->assertArrayHasKey('slug', $error['fields']);
        $error = $this->fails($token, 'update_page', ['id' => $page['id'], 'blocks' => [['type' => 'button', 'data' => ['label' => 'Go', 'url' => 'javascript:alert(1)']]]]);
        $this->assertArrayHasKey('blocks', $error['fields']);
        $this->assertStringContainsString('Unknown argument "colour"', $this->fails($token, 'create_page', ['title' => 'X', 'colour' => 'red']));
        $this->assertStringContainsString('"title" is required', $this->fails($token, 'create_page', []));
        $this->assertStringContainsString('"is_home" must be boolean', $this->fails($token, 'create_page', ['title' => 'X', 'is_home' => 'yes']));

        $this->assertSame(1, $this->ok($token, 'list_pages', ['status' => 'all'])['total']);
        $this->assertSame(0, $this->ok($token, 'list_pages', ['status' => 'draft'])['total']);
        $this->assertSame('About us', $this->ok($token, 'list_pages', ['search' => 'about'])['pages'][0]['title']);
        $this->assertContains('heading', array_column($this->ok($token, 'list_block_types')['types'], 'type'));

        $this->ok($token, 'update_page', ['id' => $page['id'], 'status' => 'draft']);
        $this->assertTrue($this->ok($token, 'delete_page', ['id' => $page['id']])['deleted']);
        $this->assertNull(Page::find($page['id']));
    }

    public function test_changes_to_published_pages_wait_for_review(): void
    {
        $editor = User::factory()->editor()->create();
        $token = $this->token($editor);
        $page = Page::factory()->create(['title' => 'Prices', 'slug' => 'prices', 'status' => Page::STATUS_PUBLISHED, 'meta_description' => 'Old.']);

        // Publishing a new page sends it for review.
        $created = $this->ok($token, 'create_page', ['title' => 'News', 'status' => 'published']);
        $this->assertSame('review', $created['page']['status']);
        $this->assertStringContainsString('sent for review', $created['note']);

        // A change to a published page becomes a proposal.
        $result = $this->ok($token, 'update_page', ['id' => $page->id, 'meta_description' => 'Our prices for 2027.', 'note' => 'Fresher description.']);
        $this->assertSame(['meta_description'], $result['changed_fields']);
        $this->assertSame('Old.', $page->fresh()->meta_description);
        $this->assertSame(1, count($this->ok($token, 'get_page', ['id' => $page->id])['pending_proposals']));
        $this->assertDatabaseHas('ai_activity', ['tool' => 'update_page', 'outcome' => 'proposed', 'subject_id' => $page->id]);

        // Nothing to propose when nothing changes.
        $this->assertSame('Nothing would change.', $this->ok($token, 'update_page', ['id' => $page->id, 'title' => 'Prices'])['note']);

        $this->assertStringContainsString('cannot be deleted by an AI assistant', $this->fails($token, 'delete_page', ['id' => $page->id]));
        $this->assertNotNull($page->fresh());

        // In the admin: shown on the page and in the list, and applied by someone who may publish.
        $proposal = Proposal::query()->sole();
        $admin = User::factory()->create();
        $this->actingAs($admin)->get('/admin/pages?filter=review')->assertSee('Prices')->assertSee('AI proposal');
        $this->actingAs($admin)->get("/admin/pages/{$page->id}/edit")
            ->assertSee('Proposed change by an AI assistant')
            ->assertSee('Fresher description.')
            ->assertSee('Our prices for 2027.');

        $this->actingAs(User::factory()->author()->create())->post("/admin/proposals/{$proposal->id}/apply")->assertForbidden();
        $this->actingAs($admin)->post("/admin/proposals/{$proposal->id}/apply")->assertRedirect(route('admin.pages.edit', $page));
        $this->assertSame('Our prices for 2027.', $page->fresh()->meta_description);
        $this->assertSame(Proposal::APPLIED, $proposal->fresh()->status);
        $this->actingAs($admin)->post("/admin/proposals/{$proposal->id}/apply")->assertNotFound();

        $this->ok($token, 'update_page', ['id' => $page->id, 'title' => 'Prices 2027']);
        $second = Proposal::query()->pending()->sole();
        $this->actingAs($admin)->post("/admin/proposals/{$second->id}/discard");
        $this->assertSame('Prices', $page->fresh()->title);

        // With review off, an editor's assistant changes it directly.
        $this->actingAs($admin)->put('/admin/settings', ['site_name' => 'MCP Zee', 'site_mode' => 'dynamic', 'ai_review_published' => '0'])->assertSessionHasNoErrors();
        $this->ok($token, 'update_page', ['id' => $page->id, 'title' => 'Prices 2027']);
        $this->assertSame('Prices 2027', $page->fresh()->title);
    }

    public function test_an_authors_assistant_has_an_authors_rights(): void
    {
        $author = User::factory()->author()->create();
        $token = $this->token($author);
        $others = Page::factory()->create(['status' => Page::STATUS_PUBLISHED]);
        Setting::put(['ai.review_published' => false]);

        // Asking to publish sends the page for review: an author cannot publish.
        $this->assertSame('review', $this->ok($token, 'create_page', ['title' => 'Mine', 'status' => 'published'])['page']['status']);
        $mine = Page::query()->where('title', 'Mine')->value('id');
        $this->ok($token, 'update_page', ['id' => $mine, 'status' => 'draft']);
        $this->assertSame('review', $this->ok($token, 'update_page', ['id' => $mine, 'status' => 'published'])['page']['status']);
        $this->assertSame('Your role does not allow this.', $this->fails($token, 'update_page', ['id' => $others->id, 'title' => 'Hacked']));
        $this->assertSame('Your role does not allow this.', $this->fails($token, 'delete_page', ['id' => $others->id]));
        $this->assertNotSame('Hacked', $others->fresh()->title);
        $this->assertDatabaseHas('ai_activity', ['tool' => 'update_page', 'outcome' => 'denied', 'user_id' => $author->id]);
    }

    public function test_media_redirects_and_seo(): void
    {
        $token = $this->token(User::factory()->editor()->create());
        Http::fake(['https://images.example.com/*' => Http::response(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png'])]);

        $fromUrl = $this->ok($token, 'upload_media', ['url' => 'https://images.example.com/dot.png', 'alt' => 'A dot'])['media'];
        $this->assertSame('A dot', $fromUrl['alt']);
        $this->assertStringStartsWith('/media/', $fromUrl['path']);
        $fromData = $this->ok($token, 'upload_media', ['data_base64' => self::PNG, 'filename' => 'pixel.png'])['media'];
        $this->assertSame(2, Media::count());

        $this->assertStringContainsString('public https://', $this->fails($token, 'upload_media', ['url' => 'http://images.example.com/dot.png']));
        $this->assertStringContainsString('public https://', $this->fails($token, 'upload_media', ['url' => 'https://127.0.0.1/secret']));
        $this->fails($token, 'upload_media', ['data_base64' => base64_encode('<?php echo 1;'), 'filename' => 'x.php']);

        $seo = $this->ok($token, 'seo_report');
        $this->assertSame(1, $seo['images_missing_alt']);
        $this->ok($token, 'update_media', ['id' => $fromData['id'], 'alt' => 'A pixel']);
        $this->assertSame(0, $this->ok($token, 'seo_report')['images_missing_alt']);
        $this->assertCount(1, $this->ok($token, 'list_media', ['search' => 'pixel'])['media']);
        $this->ok($token, 'delete_media', ['id' => $fromData['id']]);

        // The log hides file contents.
        $logged = AiActivity::query()->where('tool', 'upload_media')->get()->filter(fn ($a) => isset($a->arguments['data_base64']));
        $this->assertCount(2, $logged);
        $this->assertSame(['[hidden]'], $logged->pluck('arguments.data_base64')->unique()->values()->all());

        $redirect = $this->ok($token, 'create_redirect', ['from' => '/Old-Page/', 'to' => '/new-page'])['redirect'];
        $this->assertSame('/old-page', $redirect['from']);
        $this->fails($token, 'create_redirect', ['from' => '/old-page', 'to' => '/other']);
        $this->fails($token, 'create_redirect', ['from' => '/x', 'to' => 'javascript:alert(1)']);
        $this->assertCount(1, $this->ok($token, 'list_redirects')['redirects']);
        $this->ok($token, 'delete_redirect', ['id' => $redirect['id']]);
        $this->assertSame(0, Redirect::count());
    }

    public function test_settings_and_users_for_administrators(): void
    {
        $admin = User::factory()->create();
        $token = $this->token($admin);

        $settings = $this->ok($token, 'update_settings', ['site_name' => 'Renamed', 'seo_discourage_indexing' => true]);
        $this->assertSame('Renamed', $settings['site_name']);
        $this->assertTrue(Setting::get('seo.discourage_indexing'));
        $this->fails($token, 'update_settings', ['site_mode' => 'sideways']);
        $this->fails($token, 'update_settings', ['ai_review_published' => false]);
        $this->fails($token, 'update_settings', ['ga4_credentials' => '{}']);

        $created = $this->ok($token, 'create_user', ['name' => 'Ada', 'email' => 'ADA@example.com', 'role' => 'author'])['user'];
        $this->assertSame('ada@example.com', $created['email']);
        $this->assertSame('editor', $this->ok($token, 'update_user', ['id' => $created['id'], 'role' => 'editor'])['user']['role']);
        $this->assertStringContainsString('at least one administrator', $this->fails($token, 'update_user', ['id' => $admin->id, 'role' => 'author']));
        $this->fails($token, 'delete_user', ['id' => $admin->id]);
        $this->ok($token, 'delete_user', ['id' => $created['id']]);
        $this->assertCount(1, $this->ok($token, 'list_users')['users']);
    }

    public function test_plugins_themes_and_store_requests(): void
    {
        $token = $this->token();

        $plugins = collect($this->ok($token, 'list_plugins')['plugins'])->keyBy('slug');
        $this->assertFalse($plugins['callout']['enabled']);
        $this->assertTrue($this->ok($token, 'enable_plugin', ['slug' => 'callout'])['enabled']);
        $this->assertFalse($this->ok($token, 'disable_plugin', ['slug' => 'callout'])['enabled']);
        $this->fails($token, 'enable_plugin', ['slug' => 'nope']);

        $this->assertSame('zee-starter', $this->ok($token, 'list_themes')['active']);
        $this->fails($token, 'activate_theme', ['slug' => 'nope']);

        // Without a registry the store explains why.
        config(['zeems.store.registry' => '']);
        $this->app->forgetInstance(\App\Store\Registry::class);
        $this->assertSame('No registry is set up for the store.', $this->fails($token, 'search_store'));
    }

    public function test_an_assistant_suggests_and_an_administrator_installs(): void
    {
        $dir = $this->tempDir;
        File::ensureDirectoryExists($dir.'/plugins');
        File::ensureDirectoryExists($dir.'/source/hello');
        file_put_contents($dir.'/source/hello/plugin.json', json_encode(['name' => 'Hello', 'version' => '1.0.0', 'description' => 'Says hello.']));
        $keys = Signature::keyPair();
        file_put_contents($dir.'/key', $keys['secret']);
        $this->artisan('zeems:package', ['path' => $dir.'/source/hello', '--key' => $dir.'/key', '--out' => $dir.'/registry/packages', '--registry' => $dir.'/registry/index.json'])->assertSuccessful();

        config([
            'zeems.plugins.path' => $dir.'/plugins',
            'zeems.store.registry' => $dir.'/registry/index.json',
            'zeems.store.public_keys' => [$keys['public']],
            'zeems.store.cache_path' => $dir.'/registry.json',
        ]);
        foreach ([Hooks::class, PluginManager::class, \App\Store\Registry::class] as $class) {
            $this->app->forgetInstance($class);
        }

        $admin = User::factory()->create();
        $token = $this->token($admin);
        $found = $this->ok($token, 'search_store', ['query' => 'hello'])['packages'];
        $this->assertSame('hello', $found[0]['slug']);
        $this->assertArrayNotHasKey('installed_version', $found[0]);

        $this->ok($token, 'request_from_store', ['type' => 'plugin', 'slug' => 'hello', 'reason' => 'To greet visitors.']);
        $this->ok($token, 'request_from_store', ['type' => 'plugin', 'slug' => 'hello', 'reason' => 'Asked twice.']);
        $this->assertDatabaseCount('store_requests', 1);
        $this->fails($token, 'request_from_store', ['type' => 'plugin', 'slug' => 'nope', 'reason' => 'x']);
        $this->assertDirectoryDoesNotExist($dir.'/plugins/hello');

        $request = StoreRequest::query()->sole();
        $this->actingAs($admin)->get('/admin/store')->assertSee('Suggested by AI assistants')->assertSee('Asked twice.');
        $this->actingAs($admin)->post("/admin/store/requests/{$request->id}/approve")->assertSessionHasNoErrors();
        $this->assertFileExists($dir.'/plugins/hello/plugin.json');
        $this->assertSame('done', $request->fresh()->status);
        $this->assertSame('1.0.0', $this->ok($token, 'search_store')['packages'][0]['installed_version']);
    }

    public function test_resources_and_prompts(): void
    {
        $page = Page::factory()->create(['title' => 'Start', 'is_home' => true, 'status' => Page::STATUS_PUBLISHED]);
        $token = $this->token(User::factory()->editor()->create());

        $uris = array_column($this->rpc($token, 'resources/list')->json('result.resources'), 'uri');
        $this->assertContains('zeems://site', $uris);
        $this->assertContains('zeems://blocks', $uris);
        $this->assertContains('zeems://pages/'.$page->id, $uris);
        $this->assertContains('zeems://theme/templates/page', $uris);
        $this->assertContains('zeems://pages/{id}', array_column($this->rpc($token, 'resources/templates/list')->json('result.resourceTemplates'), 'uriTemplate'));

        $site = json_decode($this->rpc($token, 'resources/read', ['uri' => 'zeems://site'])->json('result.contents.0.text'), true);
        $this->assertSame('MCP Zee', $site['name']);
        $this->assertSame('editor', $site['you']['role']);

        $read = json_decode($this->rpc($token, 'resources/read', ['uri' => 'zeems://pages/'.$page->id])->json('result.contents.0.text'), true);
        $this->assertSame('Start', $read['title']);
        $this->assertStringContainsString('@extends', $this->rpc($token, 'resources/read', ['uri' => 'zeems://theme/templates/page'])->json('result.contents.0.text'));
        $this->rpc($token, 'resources/read', ['uri' => 'zeems://pages/999'])->assertJsonPath('error.code', -32002);
        $this->rpc($token, 'resources/read', ['uri' => 'zeems://theme/templates/..%2F..%2F.env'])->assertJsonPath('error.code', -32002);

        // An analyst cannot read pages through resources either.
        $analyst = $this->token(User::factory()->analyst()->create());
        $this->assertNotContains('zeems://blocks', array_column($this->rpc($analyst, 'resources/list')->json('result.resources'), 'uri'));
        $this->rpc($analyst, 'resources/read', ['uri' => 'zeems://pages/'.$page->id])->assertJsonPath('error.code', -32002);

        $prompts = array_column($this->rpc($token, 'prompts/list')->json('result.prompts'), 'name');
        $this->assertSame(['write_page', 'translate_page', 'missing_translations', 'improve_meta_descriptions', 'improve_search_results', 'summarize_traffic'], $prompts);
        $this->assertStringContainsString('about: Opening hours', $this->rpc($token, 'prompts/get', ['name' => 'write_page', 'arguments' => ['topic' => 'Opening hours']])->json('result.messages.0.content.text'));
        $this->rpc($token, 'prompts/get', ['name' => 'write_page'])->assertJsonPath('error.code', -32602);
        $this->assertSame(['improve_search_results', 'summarize_traffic'], array_column($this->rpc($analyst, 'prompts/list')->json('result.prompts'), 'name'));
    }

    public function test_languages_and_translations(): void
    {
        Setting::put(['site.languages' => [
            ['code' => 'en', 'name' => 'English', 'region' => 'en-GB', 'prefix' => 'en', 'published' => true],
            ['code' => 'sv', 'name' => 'Svenska', 'region' => 'sv-SE', 'prefix' => 'sv', 'published' => true],
        ]]);
        $token = $this->token(User::factory()->editor()->create());
        $page = Page::factory()->create(['title' => 'About', 'slug' => 'about', 'status' => Page::STATUS_PUBLISHED]);

        $languages = $this->ok($token, 'list_languages');
        $this->assertSame('en', $languages['main']);
        $this->assertSame(['en', 'sv'], array_column($languages['languages'], 'code'));
        $this->assertContains('translate_page', array_column($this->rpc($token, 'prompts/list')->json('result.prompts'), 'name'));

        $this->fails($token, 'create_translation', ['page_id' => $page->id, 'locale' => 'de', 'title' => 'Über']);
        $this->fails($token, 'create_translation', ['page_id' => $page->id, 'locale' => 'en', 'title' => 'About']);

        $result = $this->ok($token, 'create_translation', [
            'page_id' => $page->id, 'locale' => 'sv', 'title' => 'Om oss', 'markdown' => 'Vi är ZeeMS.', 'meta_description' => 'Om oss på svenska.', 'status' => 'published',
        ]);
        $this->assertSame('sv', $result['page']['locale']);
        $this->assertSame('/sv/om-oss', $result['page']['path']);
        $this->assertSame('review', $result['page']['status'], 'Publishing waits for review when AI changes need it.');
        $this->assertSame($page->id, $result['page']['translated_from_id']);
        $this->assertSame('/about', $result['page']['translations']['en']['path']);

        $translation = Page::query()->where('locale', 'sv')->firstOrFail();
        $this->assertSame($page->translation_group, $translation->translation_group);

        $this->fails($token, 'create_translation', ['page_id' => $page->id, 'locale' => 'sv', 'title' => 'Igen']);

        // The source changes: the translation shows what, until it is marked as up to date.
        $page->update(['meta_description' => 'New description']);
        $read = $this->ok($token, 'get_page', ['id' => $translation->id]);
        $this->assertTrue($read['outdated']);
        $this->assertSame('meta_description', $read['source_changes'][0]['part']);
        $this->assertTrue($this->ok($token, 'get_page', ['id' => $page->id])['translations']['sv']['outdated']);
        $this->assertFalse($this->ok($token, 'mark_translation_up_to_date', ['page_id' => $translation->id])['outdated']);
        $this->assertSame('Om oss', $this->ok($token, 'get_page', ['path' => '/sv/om-oss'])['title']);
        $this->assertSame(['Om oss'], array_column($this->ok($token, 'list_pages', ['locale' => 'sv'])['pages'], 'title'));

        // Entries keep the fields that need no translating.
        $type = ContentType::create(['handle' => 'event', 'name' => 'Event', 'name_plural' => 'Events', 'prefix' => 'events',
            'fields' => [['key' => 'start', 'type' => 'date', 'label' => 'Start'], ['key' => 'summary', 'type' => 'text', 'label' => 'Summary']]]);
        $entry = $type->entries()->create(['title' => 'Concert', 'slug' => 'concert', 'status' => Page::STATUS_PUBLISHED, 'fields' => ['start' => '2027-03-01', 'summary' => 'Music']]);

        $result = $this->ok($token, 'create_translation', ['entry_id' => $entry->id, 'locale' => 'sv', 'title' => 'Konsert', 'fields' => ['summary' => 'Musik']]);
        $this->assertSame(['start' => '2027-03-01', 'summary' => 'Musik'], $result['entry']['fields']);
        $this->assertSame('/sv/events/konsert', $result['entry']['path']);
        $this->assertSame('draft', $result['entry']['status']);
    }

    public function test_plugins_add_tools(): void
    {
        File::ensureDirectoryExists($this->tempDir.'/plugins');
        File::copyDirectory(base_path('plugins/not-found-log'), $this->tempDir.'/plugins/not-found-log');
        config(['zeems.plugins.path' => $this->tempDir.'/plugins']);
        foreach ([Hooks::class, PluginManager::class] as $class) {
            $this->app->forgetInstance($class);
        }
        app(PluginManager::class)->enable('not-found-log');
        $this->app->forgetInstance(PluginManager::class);
        app(PluginManager::class)->bootAll();

        $this->get('/no-such-page')->assertNotFound();
        $token = $this->token(User::factory()->editor()->create());

        $this->assertContains('not_found_log_list', $this->toolNames($token));
        $this->assertSame('/no-such-page', $this->ok($token, 'not_found_log_list')['addresses'][0]['path']);
        $this->assertNotContains('not_found_log_list', $this->toolNames($this->token(User::factory()->author()->create())));
    }

    public function test_tokens_in_the_admin(): void
    {
        $author = User::factory()->author()->create();

        $this->actingAs($author)->post('/admin/account/tokens', ['token_name' => 'Laptop', 'expires' => '30'])
            ->assertRedirect(route('admin.account.edit').'#ai');
        $plain = session('new_token');
        $this->assertStringStartsWith('zeems_', $plain);
        $this->actingAs($author)->withSession(['new_token' => $plain])->get('/admin/account')
            ->assertSee($plain)
            ->assertSee('claude mcp add --transport http zeems '.url('/mcp'), false);
        $this->actingAs($author)->get('/admin/account')->assertDontSee($plain)->assertSee('Laptop');

        $token = AccessToken::query()->sole();
        $this->assertTrue($token->expires_at->between(now()->addDays(29), now()->addDays(31)));
        $this->rpc($plain, 'ping')->assertOk();

        // Others cannot revoke it; an administrator can.
        $this->actingAs(User::factory()->editor()->create())->delete("/admin/tokens/{$token->id}")->assertForbidden();
        $this->ok($plain, 'create_page', ['title' => 'From AI']);
        $admin = User::factory()->create();
        $this->actingAs($admin)->get('/admin/ai')->assertOk()->assertSee('Laptop')->assertSee('create_page');
        $this->actingAs($author)->get('/admin/ai')->assertForbidden();
        $this->actingAs($admin)->delete("/admin/tokens/{$token->id}");
        $this->rpc($plain, 'ping')->assertUnauthorized();

        // The log keeps the name of a revoked token.
        $this->assertSame('Laptop', AiActivity::query()->where('tool', 'create_page')->sole()->token_name);
    }

    public function test_the_stdio_server(): void
    {
        $plain = $this->token(User::factory()->editor()->create());
        $input = fopen('php://memory', 'r+');
        fwrite($input, json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18']])."\n");
        fwrite($input, json_encode(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])."\n");
        fwrite($input, json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'create_page', 'arguments' => ['title' => 'Via stdio']]])."\n");
        rewind($input);
        $this->app->instance('zeems.mcp.stdin', $input);

        $this->artisan('zeems:mcp', ['--token' => $plain])
            ->expectsOutputToContain('"protocolVersion":"2025-06-18"')
            ->expectsOutputToContain('Via stdio')
            ->assertSuccessful();

        $this->assertDatabaseHas('pages', ['title' => 'Via stdio']);
        $this->artisan('zeems:mcp', ['--token' => 'zeems_wrong'])->assertFailed();
    }
}
