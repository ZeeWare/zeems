<?php

namespace Tests\Feature;

use App\Content\Presets;
use App\Mcp\Registry;
use App\Models\AccessToken;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Static\StaticSiteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Relations, categories and tags, feeds, and content types from plugins. */
class ContentTypesPhase2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Content Zee', 'site.locale' => 'en', 'static.auto_build' => false]);
        ContentType::flushCache();
    }

    private function news(): ContentType
    {
        return ContentType::create(Presets::all()['post']);
    }

    private function newsPost(ContentType $type, string $title, array $fields, array $extra = []): Entry
    {
        return $type->entries()->create($extra + [
            'title' => $title,
            'slug' => Str::slug($title),
            'status' => Page::STATUS_PUBLISHED,
            'published_at' => now()->subDay(),
            'fields' => $fields,
            'blocks' => [],
        ]);
    }

    public function test_entries_link_to_entries_of_another_type(): void
    {
        $places = ContentType::create([
            'handle' => 'place', 'name' => 'Place', 'name_plural' => 'Places', 'prefix' => 'places',
            'fields' => [['key' => 'address', 'type' => 'text', 'label' => 'Address', 'schema' => 'address']],
            'settings' => ['schema_type' => null],
        ]);
        $events = ContentType::create(['handle' => 'event', 'name' => 'Event', 'name_plural' => 'Events', 'prefix' => 'events',
            'fields' => [
                ['key' => 'start', 'type' => 'datetime', 'label' => 'Starts', 'schema' => 'startDate'],
                ['key' => 'place', 'type' => 'entry', 'label' => 'Place', 'target' => 'place', 'schema' => 'location'],
                ['key' => 'speakers', 'type' => 'entry', 'label' => 'Speakers', 'target' => 'place', 'multiple' => true],
            ],
            'settings' => ['schema_type' => 'Event'],
        ]);
        $park = $places->entries()->create(['title' => 'The Park', 'slug' => 'the-park', 'status' => 'published', 'fields' => ['address' => 'Park road 1']]);
        $hall = $places->entries()->create(['title' => 'The Hall', 'slug' => 'the-hall', 'status' => 'draft', 'fields' => []]);
        $editor = User::factory()->editor()->create();

        $this->actingAs($editor)->get('/admin/content/event/create')->assertSee('<option value="'.$park->id.'"', false)->assertSee('name="fields[speakers][]"', false);

        // Only entries of the target type.
        $other = Page::factory()->create();
        $this->actingAs($editor)->post('/admin/content/event', ['title' => 'Bad', 'status' => 'draft', 'fields' => ['place' => 99999]])->assertSessionHasErrors('fields.place');
        $this->actingAs($editor)->post('/admin/content/event', ['title' => 'Concert', 'status' => 'published', 'fields' => [
            'start' => '2027-05-01T19:00', 'place' => (string) $park->id, 'speakers' => [(string) $park->id, (string) $hall->id],
        ]])->assertSessionHasNoErrors();

        $event = Entry::query()->where('title', 'Concert')->sole();
        $this->assertSame($park->id, $event->field('place'));
        $this->assertSame([$park->id, $hall->id], $event->field('speakers'));

        $this->get('/events/concert')->assertOk()
            ->assertSee('<a href="'.url('/places/the-park').'">The Park</a>', false)
            ->assertDontSee('The Hall') // a draft
            ->assertSee('"location":{"@type":"Place","name":"The Park","url":"'.url('/places/the-park').'"}', false);

        // The place lists what links to it.
        $this->get('/places/the-park')->assertOk()->assertSee('Linked here')->assertSee('Concert');
        $this->assertSame(['Concert'], $park->linkedFrom()->pluck('title')->all());

        // A relation field must name what it links to.
        $this->actingAs(User::factory()->create())->post('/admin/content-types', [
            'name' => 'X', 'name_plural' => 'Xs', 'handle' => 'x', 'prefix' => 'xs',
            'fields' => [['label' => 'Thing', 'key' => 'thing', 'type' => 'entry']],
        ])->assertSessionHasErrors('fields.0.target');
    }

    public function test_categories_and_tags_have_their_own_pages(): void
    {
        $news = $this->news();
        $this->assertSame('category', $news->field('category')->segment);
        $editor = User::factory()->editor()->create();

        $this->actingAs($editor)->post('/admin/content/post', ['title' => 'Big launch', 'status' => 'published', 'published_at' => now()->subHour()->toDateTimeString(),
            'fields' => ['category' => 'press', 'tags' => 'Launch, Product,  launch , Big News']])->assertSessionHasNoErrors();
        $this->newsPost($news, 'Small update', ['category' => 'news', 'tags' => ['Product']]);
        $this->newsPost($news, 'Hidden', ['category' => 'press', 'tags' => ['Secret']], ['status' => 'draft']);

        $this->assertSame(['Launch', 'Product', 'Big News'], Entry::query()->where('title', 'Big launch')->sole()->field('tags'));

        $this->get('/news/category/press')->assertOk()
            ->assertSee('<h1>Press releases</h1>', false)
            ->assertSee('Big launch')->assertDontSee('Small update')->assertDontSee('Hidden')
            ->assertSee('<link rel="canonical" href="'.url('/news/category/press').'">', false);
        $this->get('/news/tag/product')->assertOk()->assertSee('Big launch')->assertSee('Small update');
        $this->get('/news/tag/big-news')->assertOk()->assertSee('Big launch');
        $this->get('/news/tag/secret')->assertNotFound();
        $this->get('/news/category/nope')->assertNotFound();
        $this->get('/news/nope/press')->assertNotFound();

        // The archive lists the categories and tags in use, and entries link to theirs.
        $this->get('/news')->assertSee('href="'.url('/news/category/press').'"', false)->assertSee('href="'.url('/news/tag/launch').'"', false)->assertDontSee('/news/tag/secret');
        $this->get('/news/big-launch')->assertSee('<a href="'.url('/news/tag/product').'" rel="tag">Product</a>', false);
        $this->get('/sitemap.xml')->assertSee(url('/news/category/press'))->assertSee(url('/news/tag/product'));

        // The list block can show one category.
        Page::factory()->create(['slug' => 'start', 'is_home' => true, 'status' => 'published', 'blocks' => [
            ['id' => 'b', 'type' => 'entries', 'data' => ['content_type' => 'post', 'count' => 3, 'term' => 'post:category:news', 'heading' => 'News only']],
        ]]);
        $this->get('/')->assertSee('News only')->assertSee('Small update')->assertDontSee('Big launch');
    }

    public function test_an_rss_feed_per_type(): void
    {
        $news = $this->news();
        $this->newsPost($news, 'First & best', ['summary' => 'Read <all> about it.', 'category' => 'press', 'tags' => ['Launch']]);
        $this->newsPost($news, 'Draft', [], ['status' => 'draft']);

        $response = $this->get('/news/feed.xml')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');
        $xml = simplexml_load_string($response->getContent());
        $this->assertSame('News – Content Zee', (string) $xml->channel->title);
        $this->assertCount(1, $xml->channel->item);
        $this->assertSame('First & best', (string) $xml->channel->item[0]->title);
        $this->assertSame(url('/news/first-best'), (string) $xml->channel->item[0]->link);
        $this->assertSame(['Press releases', 'Launch'], array_map('strval', iterator_to_array($xml->channel->item[0]->category, false)));
        $this->assertStringContainsString('Read <all> about it.', (string) $xml->channel->item[0]->description);

        $this->get('/news')->assertSee('<link rel="alternate" type="application/rss+xml" title="News" href="'.url('/news/feed.xml').'">', false);

        // Static builds write the feed and the category pages.
        Setting::put(['site.mode' => 'static', 'static.url' => 'https://www.example.com']);
        app(StaticSiteBuilder::class)->build();
        $out = config('zeems.static.path');
        $this->assertStringContainsString('<rss version="2.0"', file_get_contents($out.'/news/feed.xml'));
        $this->assertFileExists($out.'/news/category/press/index.html');
        $this->assertFileExists($out.'/news/tag/launch/index.html');

        // Types without a feed have none.
        $news->update(['settings' => ['feed' => false] + $news->settings]);
        ContentType::flushCache();
        $this->get('/news/feed.xml')->assertNotFound();
    }

    public function test_plugins_bring_content_types(): void
    {
        $dir = $this->tempDir.'/plugins';
        File::ensureDirectoryExists($dir.'/events/content-types');
        file_put_contents($dir.'/events/plugin.json', json_encode(['name' => 'Events', 'version' => '1.0.0']));
        file_put_contents($dir.'/events/content-types/event.json', json_encode([
            'handle' => 'event',
            'name' => ['en' => 'Event', 'sv' => 'Evenemang'],
            'name_plural' => ['en' => 'Events', 'sv' => 'Evenemang'],
            'prefix' => 'events',
            'fields' => [
                ['key' => 'start', 'type' => 'datetime', 'label' => ['en' => 'Starts', 'sv' => 'Börjar'], 'required' => true, 'schema' => 'startDate'],
                ['key' => 'kind', 'type' => 'select', 'label' => 'Kind', 'options' => ['talk' => 'Talk', 'concert' => 'Concert'], 'segment' => 'kind'],
            ],
            'settings' => ['schema_type' => 'Event', 'sort_by' => 'start', 'sort_direction' => 'asc'],
        ]));
        file_put_contents($dir.'/events/content-types/broken.json', '{"handle": "broken", "prefix": "admin"}');
        config(['zeems.plugins.path' => $dir]);
        foreach ([Hooks::class, PluginManager::class] as $class) {
            $this->app->forgetInstance($class);
        }

        app(PluginManager::class)->enable('events');
        $type = ContentType::query()->where('handle', 'event')->sole();
        $this->assertSame('plugin:events', $type->source);
        $this->assertTrue($type->isLocked());
        $this->assertSame('kind', $type->field('kind')->segment);
        $this->assertSame('Starts', $type->field('start')->label);

        $admin = User::factory()->create();
        $this->actingAs($admin)->get('/admin/content-types')->assertSee('the plugin Events')->assertSee('broken.json cannot be used');
        $this->actingAs($admin)->get("/admin/content-types/{$type->id}/edit")->assertSee('This content type comes from the plugin Events')->assertSee('<fieldset class="plain-fieldset" disabled>', false);

        // Names and address can change; fields stay as the plugin has them.
        $this->actingAs($admin)->put("/admin/content-types/{$type->id}", ['name' => 'Event', 'name_plural' => 'Happenings', 'prefix' => 'happenings', 'fields' => []])
            ->assertSessionHasNoErrors();
        $type->refresh();
        $this->assertSame(['happenings', 'Happenings'], [$type->prefix, $type->name_plural]);
        $this->assertCount(2, $type->fieldList());

        // A new version of the file updates the fields, and keeps the address.
        $json = json_decode(file_get_contents($dir.'/events/content-types/event.json'), true);
        $json['fields'][] = ['key' => 'end', 'type' => 'datetime', 'label' => 'Ends'];
        file_put_contents($dir.'/events/content-types/event.json', json_encode($json));
        $this->actingAs($admin)->get('/admin/content-types');
        $type->refresh();
        $this->assertCount(3, $type->fieldList());
        $this->assertSame('happenings', $type->prefix);

        // Made our own, it no longer follows the file.
        $this->actingAs($admin)->post("/admin/content-types/{$type->id}/detach")->assertRedirect();
        $this->assertFalse($type->fresh()->isLocked());
        $json['fields'] = [];
        file_put_contents($dir.'/events/content-types/event.json', json_encode($json));
        $this->actingAs($admin)->get('/admin/content-types')->assertDontSee('event.json');
        $this->assertCount(3, $type->fresh()->fieldList());

        // A handle a type made in the admin has is not taken over.
        ContentType::query()->delete();
        ContentType::create(['handle' => 'event', 'name' => 'Mine', 'name_plural' => 'Mine', 'prefix' => 'mine', 'fields' => [], 'settings' => []]);
        $this->actingAs($admin)->get('/admin/content-types')->assertSee('already has one with that code name');
        $this->assertSame('Mine', ContentType::query()->where('handle', 'event')->value('name'));
    }

    public function test_ai_assistants_use_tags_and_relations(): void
    {
        $this->app->forgetInstance(Registry::class);
        $news = $this->news();
        $this->newsPost($news, 'Old', ['tags' => ['Launch']]);
        $token = AccessToken::issue(User::factory()->editor()->create(), 'Test')['plain'];
        $call = fn (string $tool, array $args = []) => $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $args]])
            ->json('result');

        $type = json_decode($call('list_content_types')['content'][0]['text'], true)['content_types'][0];
        $tags = collect($type['fields'])->firstWhere('key', 'tags');
        $this->assertSame(['Launch'], $tags['values_in_use']);
        $this->assertSame('tag', $tags['segment']);

        $result = $call('create_entry', ['type' => 'post', 'title' => 'New', 'fields' => ['tags' => ['Launch', 'AI'], 'category' => 'press']]);
        $this->assertFalse($result['isError'], json_encode($result));
        $this->assertSame(['Launch', 'AI'], Entry::query()->where('title', 'New')->sole()->field('tags'));
        $this->assertTrue($call('create_entry', ['type' => 'post', 'title' => 'Bad', 'fields' => ['category' => 'gossip']])['isError']);
    }
}
