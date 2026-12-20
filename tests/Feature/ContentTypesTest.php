<?php

namespace Tests\Feature;

use App\Content\Presets;
use App\Mcp\Registry;
use App\Models\AccessToken;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;
use App\Models\Proposal;
use App\Models\Redirect;
use App\Models\Setting;
use App\Models\User;
use App\Static\StaticSiteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ContentTypesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Content Zee', 'site.locale' => 'en', 'static.auto_build' => false]);
        ContentType::flushCache();
    }

    private function events(array $overrides = []): ContentType
    {
        $preset = Presets::all()['event'];

        return ContentType::create($overrides + $preset);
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

    public function test_an_administrator_creates_a_content_type_from_a_preset(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/admin/content-types')->assertOk()->assertSee('Start from a template')->assertSee('Events');
        $this->actingAs($admin)->get('/admin/content-types/create?preset=event')->assertOk()
            ->assertSee('value="events"', false)
            ->assertSee('value="startDate"', false);

        $this->actingAs($admin)->post('/admin/content-types', [
            'name' => 'Event', 'name_plural' => 'Events', 'handle' => 'event', 'prefix' => 'events',
            'fields' => [
                ['label' => 'Starts', 'key' => 'start', 'type' => 'datetime', 'required' => '1', 'schema' => 'startDate'],
                ['label' => 'Kind', 'key' => 'kind', 'type' => 'select', 'options' => "concert|Concert\nTalk"],
                ['label' => '', 'key' => ''],
            ],
            'settings' => ['blocks' => '1', 'archive' => '1', 'sort_by' => 'start', 'sort_direction' => 'asc', 'per_page' => 10, 'schema_type' => 'Event'],
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/content/event');

        $type = ContentType::query()->sole();
        $this->assertSame(['concert' => 'Concert', 'talk' => 'Talk'], $type->field('kind')->options);
        $this->assertTrue($type->field('start')->required);
        $this->assertSame('start', $type->setting('sort_by'));

        // The menu has the type, for those who write.
        $this->actingAs(User::factory()->author()->create())->get('/admin')->assertSee('href="'.url('/admin/content/event').'"', false);
        $this->actingAs(User::factory()->editor()->create())->get('/admin/content-types')->assertForbidden();
    }

    public function test_content_types_are_checked(): void
    {
        $admin = User::factory()->create();
        Page::factory()->create(['slug' => 'about']);
        $this->events();

        $base = ['name' => 'X', 'name_plural' => 'Xs', 'handle' => 'x', 'settings' => ['archive' => '1']];
        foreach ([
            ['prefix' => 'admin'],
            ['prefix' => 'about'],
            ['prefix' => 'events'],
            ['prefix' => 'Bad Prefix'],
            ['prefix' => 'ok', 'handle' => 'event'],
            ['prefix' => 'ok', 'fields' => [['label' => 'A', 'key' => 'a'], ['label' => 'B', 'key' => 'a']]],
            ['prefix' => 'ok', 'fields' => [['label' => 'A', 'key' => '1bad']]],
            ['prefix' => 'ok', 'fields' => [['label' => 'A', 'key' => 'a', 'type' => 'select', 'options' => '']]],
        ] as $case) {
            $this->actingAs($admin)->post('/admin/content-types', $case + $base)->assertSessionHasErrors();
        }

        $this->assertSame(1, ContentType::count());

        // A page cannot take a type's address.
        $this->actingAs($admin)->post('/admin/pages', ['title' => 'Events', 'slug' => 'events', 'status' => 'draft'])->assertSessionHasErrors('slug');
    }

    public function test_writing_entries_with_roles_and_validation(): void
    {
        $type = $this->events();
        $author = User::factory()->author()->create();

        $this->actingAs($author)->get('/admin/content/event/create')->assertOk()->assertSee('name="fields[start]"', false)->assertSee('type="datetime-local"', false);

        $this->actingAs($author)->post('/admin/content/event', ['title' => 'Spring concert', 'status' => 'published', 'fields' => ['start' => '2027-03-12T19:00']])
            ->assertSessionHasErrors('status');
        $this->actingAs($author)->post('/admin/content/event', ['title' => 'Spring concert', 'status' => 'draft', 'fields' => ['price' => 'free']])
            ->assertSessionHasErrors(['fields.start', 'fields.price']);
        $this->actingAs($author)->post('/admin/content/event', ['title' => 'Spring concert', 'status' => 'review', 'fields' => ['start' => '2027-03-12T19:00', 'price' => '150', 'tickets' => 'javascript:alert(1)']])
            ->assertSessionHasErrors('fields.tickets');
        $this->actingAs($author)->post('/admin/content/event', ['title' => 'Spring concert', 'status' => 'review', 'fields' => ['start' => '2027-03-12T19:00', 'price' => '150']])
            ->assertSessionHasNoErrors();

        $entry = Entry::query()->sole();
        $this->assertSame('spring-concert', $entry->slug);
        $this->assertSame(150, $entry->field('price'));
        $this->assertSame('2027-03-12T19:00', $entry->field('start'));
        $this->assertSame($author->id, $entry->author_id);

        // An editor publishes; the author can no longer change it.
        $editor = User::factory()->editor()->create();
        $this->actingAs($editor)->get('/admin/content/event?filter=review')->assertSee('Spring concert');
        $this->actingAs($editor)->put("/admin/content/event/{$entry->id}", ['title' => 'Spring concert', 'slug' => 'spring', 'status' => 'published', 'fields' => ['start' => '2027-03-12T19:00']])
            ->assertSessionHasNoErrors();
        $this->actingAs($author)->get("/admin/content/event/{$entry->id}/edit")->assertForbidden();

        // A new address keeps the old one working.
        $this->assertSame('/events/spring', Redirect::findFor('/events/spring-concert')->to_path);

        // Entries belong to their type.
        $other = ContentType::create(Presets::all()['product']);
        $this->actingAs($editor)->get("/admin/content/{$other->handle}/{$entry->id}/edit")->assertNotFound();
    }

    public function test_entries_and_the_archive_on_the_site(): void
    {
        $type = $this->events(['settings' => ['schema_type' => 'Event', 'sort_by' => 'start', 'sort_direction' => 'asc', 'hide_past' => true, 'per_page' => 2]]);
        $this->event($type, 'Spring concert', now()->addMonth()->format('Y-m-d\T19:00'));
        $this->event($type, 'Summer fair', now()->addMonths(3)->format('Y-m-d\T12:00'));
        $this->event($type, 'Autumn talk', now()->addMonths(6)->format('Y-m-d\T18:00'));
        $this->event($type, 'Last year', now()->subYear()->format('Y-m-d\T18:00'));
        $this->event($type, 'Secret', now()->addWeek()->format('Y-m-d\T18:00'), ['status' => Page::STATUS_DRAFT]);

        $this->get('/events/spring-concert')->assertOk()
            ->assertSee('<h1>Spring concert</h1>', false)
            ->assertSee('Welcome to Spring concert.')
            ->assertSee('Göteborg')
            ->assertSee('"@type":"Event"', false)
            ->assertSee('"startDate":"', false)
            ->assertSee('"location":{"@type":"Place","name":"Göteborg"', false)
            ->assertSee('"offers":{"@type":"Offer"', false)
            ->assertSee('"price":150,"priceCurrency":"SEK"', false)
            ->assertSee('"@type":"BreadcrumbList"', false);

        // Sorted by start, past ones hidden, two per page.
        $this->get('/events')->assertOk()
            ->assertSeeInOrder(['Spring concert', 'Summer fair'])
            ->assertDontSee('Autumn talk')
            ->assertDontSee('Last year')
            ->assertDontSee('Secret')
            ->assertSee('<link rel="next" href="'.url('/events/page/2').'">', false)
            ->assertSee('"@type":"CollectionPage"', false);
        $this->get('/events/page/2')->assertOk()->assertSee('Autumn talk')->assertSee('<link rel="prev"', false);
        $this->get('/events/page/3')->assertNotFound();
        $this->get('/events/secret')->assertNotFound();
        $this->get('/Events/Spring-Concert')->assertRedirect('/events/spring-concert');

        // The menu and the sitemap.
        $this->get('/events')->assertSee('href="'.url('/events').'"', false);
        $this->get('/sitemap.xml')->assertSee(url('/events/spring-concert'))->assertSee(url('/events/page/2'))->assertDontSee('secret');

        // Staff see drafts.
        $this->actingAs(User::factory()->create())->get('/events/secret')->assertOk()->assertSee('Draft');
    }

    public function test_the_list_of_content_block_and_static_builds(): void
    {
        $type = $this->events(['settings' => ['sort_by' => 'start', 'sort_direction' => 'asc']]);
        $this->event($type, 'Spring concert', '2027-03-12T19:00');
        $this->event($type, 'Summer fair', '2027-06-12T12:00');
        Page::factory()->create(['slug' => 'start', 'is_home' => true, 'status' => Page::STATUS_PUBLISHED, 'blocks' => [
            ['id' => 'b', 'type' => 'entries', 'data' => ['content_type' => 'event', 'count' => 3, 'heading' => 'Coming up', 'more' => true]],
        ]]);

        $this->get('/')->assertSee('Coming up')->assertSeeInOrder(['Spring concert', 'Summer fair'])->assertSee('All Events');

        Setting::put(['site.mode' => 'static', 'static.url' => 'https://www.example.com']);
        app(StaticSiteBuilder::class)->build();
        $out = config('zeems.static.path');
        $this->assertFileExists($out.'/events/index.html');
        $this->assertFileExists($out.'/events/spring-concert/index.html');
        $this->assertStringContainsString('https://www.example.com/events/summer-fair', file_get_contents($out.'/events/index.html'));
    }

    public function test_changing_a_prefix_and_deleting_a_type(): void
    {
        $admin = User::factory()->create();
        $type = $this->events();
        $this->event($type, 'Spring concert', '2027-03-12T19:00');

        $this->actingAs($admin)->put("/admin/content-types/{$type->id}", [
            'name' => 'Event', 'name_plural' => 'Events', 'prefix' => 'calendar',
            'fields' => $type->fields, 'settings' => ['archive' => '1'],
        ])->assertSessionHasNoErrors();
        $this->get('/events/spring-concert')->assertRedirect('/calendar/spring-concert');
        $this->get('/calendar/spring-concert')->assertOk();

        $this->actingAs($admin)->delete("/admin/content-types/{$type->id}")->assertSessionHasErrors('type');
        $type->entries()->delete();
        $this->actingAs($admin)->delete("/admin/content-types/{$type->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, ContentType::count());
    }

    public function test_ai_assistants_write_entries(): void
    {
        $this->app->forgetInstance(Registry::class);
        $type = $this->events();
        $token = AccessToken::issue(User::factory()->editor()->create(), 'Test')['plain'];
        $call = fn (string $tool, array $args = []) => $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $args]])
            ->json('result');

        $types = json_decode($call('list_content_types')['content'][0]['text'], true)['content_types'];
        $this->assertSame('event', $types[0]['handle']);
        $this->assertSame('startDate', collect($types[0]['fields'])->firstWhere('key', 'start')['schema']);

        $result = $call('create_entry', ['type' => 'event', 'title' => 'AI fair', 'fields' => ['start' => '2027-05-01T10:00', 'location' => 'Malmö'], 'status' => 'published']);
        $this->assertFalse($result['isError']);
        $entry = Entry::query()->sole();
        $this->assertSame('review', $entry->status);
        $this->assertSame('Malmö', $entry->field('location'));

        $result = $call('create_entry', ['type' => 'event', 'title' => 'No start']);
        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('fields.start', $result['content'][0]['text']);
        $this->assertTrue($call('create_entry', ['type' => 'nope', 'title' => 'X'])['isError']);

        $call('update_entry', ['id' => $entry->id, 'fields' => ['location' => 'Lund']]);
        $this->assertSame('Lund', $entry->fresh()->field('location'));
        $this->assertSame('2027-05-01T10:00', $entry->fresh()->field('start'));

        // A change to a published entry becomes a proposal that a person applies.
        $entry->update(['status' => Page::STATUS_PUBLISHED]);
        $result = $call('update_entry', ['id' => $entry->id, 'title' => 'Changed', 'fields' => ['location' => 'Ystad'], 'note' => 'Moved.']);
        $this->assertFalse($result['isError']);
        $this->assertSame(['title', 'fields.location'], $result['structuredContent']['changed_fields']);
        $this->assertSame('AI fair', $entry->fresh()->title);
        $this->assertTrue($call('delete_entry', ['id' => $entry->id])['isError']);

        $admin = User::factory()->create();
        $this->actingAs($admin)->get('/admin/content/event?filter=review')->assertSee('AI fair')->assertSee('AI proposal');
        $this->actingAs($admin)->get("/admin/content/event/{$entry->id}/edit")
            ->assertSee('Proposed change by an AI assistant')->assertSee('Moved.')->assertSee('Ystad');
        $proposal = Proposal::query()->sole();
        $this->actingAs($admin)->post("/admin/proposals/{$proposal->id}/apply")->assertRedirect(route('admin.entries.edit', [$type, $entry]));
        $this->assertSame('Changed', $entry->fresh()->title);
        $this->assertSame('Ystad', $entry->fresh()->field('location'));
        $this->assertSame('2027-05-01T10:00', $entry->fresh()->field('start'));
    }
}
