<?php

namespace Tests\Feature;

use App\Content\Presets;
use App\Mcp\Registry;
use App\Models\AccessToken;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Repeating field groups, and export and import. */
class ContentTypesPhase3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Content Zee', 'site.locale' => 'en', 'static.auto_build' => false]);
        ContentType::flushCache();
    }

    public function test_a_repeating_group_of_fields(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post('/admin/content-types', [
            'name' => 'Event', 'name_plural' => 'Events', 'handle' => 'event', 'prefix' => 'events',
            'fields' => [['label' => 'Programme', 'key' => 'program', 'type' => 'group', 'schema' => 'subEvent:Event',
                'fields' => "time | Time | datetime | startDate\ntitle | What | text | name\nfree | Free | checkbox"]],
            'settings' => ['archive' => '1', 'schema_type' => 'Event'],
        ])->assertSessionHasNoErrors();

        $field = ContentType::query()->sole()->field('program');
        $this->assertSame(['time', 'title', 'free'], array_map(fn ($s) => $s->key, $field->subfields));
        $this->assertSame('subEvent', $field->schemaProperty());
        $this->assertSame('Event', $field->schemaType());

        // Bad lines are explained.
        $this->actingAs($admin)->post('/admin/content-types', [
            'name' => 'X', 'name_plural' => 'Xs', 'handle' => 'x', 'prefix' => 'xs',
            'fields' => [['label' => 'Rows', 'key' => 'rows', 'type' => 'group', 'fields' => "ok | OK | text\nbad key | Bad | tags"]],
        ])->assertSessionHasErrors('fields.0.fields');

        $editor = $this->actingAs($admin)->get('/admin/content/event/create')->assertSee('data-group-editor', false)->assertSee('fields[program][__ROW__][time]', false);
        // The editor's script declares its variables once; a second copy would stop it.
        $this->assertSame(1, substr_count($editor->getContent(), 'let rowCount'));

        $this->actingAs($admin)->post('/admin/content/event', ['title' => 'Festival', 'status' => 'published', 'fields' => ['program' => [
            '0' => ['time' => '2027-06-01T12:00', 'title' => 'Doors open', 'free' => '1'],
            'n1' => ['time' => '', 'title' => '', 'free' => '0'],
            'n2' => ['time' => '2027-06-01T13:00', 'title' => 'First band', 'free' => '0'],
        ]]])->assertSessionHasNoErrors();

        $entry = Entry::query()->sole();
        $this->assertSame([
            ['time' => '2027-06-01T12:00', 'title' => 'Doors open', 'free' => true],
            ['time' => '2027-06-01T13:00', 'title' => 'First band', 'free' => false],
        ], $entry->field('program'));

        $this->get('/events/festival')->assertOk()
            ->assertSee('<table class="entry-group entry-group-program">', false)
            ->assertSeeInOrder(['Doors open', 'First band'])
            ->assertSee('"subEvent":[{"@type":"Event","startDate":"2027-06-01T12:00:00', false)
            ->assertSee('"name":"First band"', false);

        // Rows are checked like fields, and an empty group is allowed.
        $this->actingAs($admin)->put("/admin/content/event/{$entry->id}", ['title' => 'Festival', 'slug' => 'festival', 'status' => 'published',
            'fields' => ['program' => [['time' => 'soon', 'title' => 'X']]]])->assertSessionHasErrors('fields.program.0.time');
        $this->actingAs($admin)->put("/admin/content/event/{$entry->id}", ['title' => 'Festival', 'slug' => 'festival', 'status' => 'published',
            'fields' => ['program' => '']])->assertSessionHasNoErrors();
        $this->assertNull($entry->fresh()->field('program'));

        // AI assistants fill in rows too.
        $this->app->forgetInstance(Registry::class);
        $token = AccessToken::issue(User::factory()->editor()->create(), 'Test')['plain'];
        $result = $this->withHeaders(['Authorization' => 'Bearer '.$token])->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => [
            'name' => 'create_entry', 'arguments' => ['type' => 'event', 'title' => 'AI fest', 'fields' => ['program' => [['time' => '2027-07-01T10:00', 'title' => 'Talk']]]],
        ]])->json('result');
        $this->assertFalse($result['isError'], json_encode($result));
        $this->assertSame('Talk', Entry::query()->where('title', 'AI fest')->sole()->field('program')[0]['title']);
    }

    private function site(): void
    {
        $places = ContentType::create(['handle' => 'place', 'name' => 'Place', 'name_plural' => 'Places', 'prefix' => 'places',
            'fields' => [['key' => 'address', 'type' => 'text', 'label' => 'Address']], 'settings' => []]);
        // The events link to places, and come first in the file.
        $events = ContentType::create(Presets::all()['event']);
        $events->update(['fields' => [...$events->getAttribute('fields'), ['key' => 'place', 'type' => 'entry', 'label' => 'Place', 'target' => 'place']]]);
        $events->update(['id' => $events->id]);
        ContentType::query()->whereKey($places->id)->update(['id' => 100]);
        ContentType::flushCache();
        $places = ContentType::find(100);

        $park = $places->entries()->create(['title' => 'The Park', 'slug' => 'the-park', 'status' => 'published', 'fields' => ['address' => 'Park road 1']]);
        $events->entries()->create(['title' => 'Concert', 'slug' => 'concert', 'status' => 'published', 'author_id' => User::factory()->create(['email' => 'ada@example.com'])->id,
            'fields' => ['start' => '2027-05-01T19:00', 'place' => $park->id, 'program' => [['time' => '2027-05-01T19:00', 'title' => 'Opening']]],
            'blocks' => [['id' => 'a', 'type' => 'text', 'data' => ['markdown' => 'Hello']]]]);
    }

    public function test_export_and_import_move_types_and_entries(): void
    {
        $this->site();
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->get('/admin/content-types/export?entries=1')->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename="zeems-content-', $response->headers->get('Content-Disposition'));
        $data = json_decode($response->getContent(), true);
        $this->assertSame(1, $data['zeems_export']);
        $this->assertCount(2, $data['content_types']);
        $concert = collect($data['entries'])->firstWhere('slug', 'concert');
        $this->assertSame('place:the-park', $concert['fields']['place']);
        $this->assertSame('ada@example.com', $concert['author']);

        // Onto an empty site.
        Entry::query()->delete();
        ContentType::query()->delete();
        ContentType::flushCache();
        $file = UploadedFile::fake()->createWithContent('content.json', json_encode($data));

        $this->actingAs($admin)->post('/admin/content-types/import', ['file' => $file])->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($s) => str_contains($s, '2 new and 0 updated content types, 2 new and 0 updated entries'));

        $concert = Entry::query()->where('slug', 'concert')->sole();
        $park = Entry::query()->where('slug', 'the-park')->sole();
        $this->assertSame($park->id, $concert->field('place'));
        $this->assertSame('Opening', $concert->field('program')[0]['title']);
        $this->assertSame('ada@example.com', $concert->author->email);
        $this->assertSame('Hello', $concert->blocks[0]['data']['markdown']);
        $this->get('/events/concert')->assertOk()->assertSee('The Park');

        // Again: nothing new, nothing changed unless asked.
        $concert->update(['title' => 'Changed here']);
        $file = UploadedFile::fake()->createWithContent('content.json', json_encode($data));
        $this->actingAs($admin)->post('/admin/content-types/import', ['file' => $file])
            ->assertSessionHas('status', fn ($s) => str_contains($s, ':types_skipped') === false && str_contains($s, '2 content types and 2 entries'));
        $this->assertSame('Changed here', $concert->fresh()->title);

        $file = UploadedFile::fake()->createWithContent('content.json', json_encode($data));
        $this->actingAs($admin)->post('/admin/content-types/import', ['file' => $file, 'update_entries' => '1']);
        $this->assertSame('Concert', $concert->fresh()->title);
        $this->assertSame($park->id, $concert->fresh()->field('place'));
    }

    public function test_imports_report_what_could_not_be_done(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->post('/admin/content-types/import', ['file' => UploadedFile::fake()->createWithContent('x.json', '{"hello": 1}')])
            ->assertSessionHasErrors('file');
        $this->actingAs(User::factory()->editor()->create())->post('/admin/content-types/import', ['file' => UploadedFile::fake()->createWithContent('x.json', '{}')])
            ->assertForbidden();

        $data = [
            'zeems_export' => 1,
            'content_types' => [
                ['handle' => 'news', 'name' => 'Post', 'name_plural' => 'News', 'prefix' => 'admin', 'fields' => []],
                ['handle' => 'event', 'name' => 'Event', 'name_plural' => 'Events', 'prefix' => 'events', 'fields' => [
                    ['key' => 'place', 'type' => 'entry', 'label' => 'Place', 'target' => 'event'],
                ]],
            ],
            'entries' => [
                ['type' => 'event', 'title' => 'Concert', 'slug' => 'concert', 'status' => 'published', 'fields' => ['place' => 'event:nowhere']],
                ['type' => 'event', 'title' => '', 'slug' => 'untitled'],
                ['type' => 'news', 'title' => 'Hello', 'slug' => 'hello'],
            ],
        ];

        $this->actingAs($admin)->post('/admin/content-types/import', ['file' => UploadedFile::fake()->createWithContent('x.json', json_encode($data))]);
        $errors = session('import_errors');
        $this->assertCount(4, $errors, json_encode($errors));
        $this->assertStringContainsString('The content type "news"', $errors[0]);
        $this->assertStringContainsString('event:untitled', $errors[1]);
        $this->assertStringContainsString('news:hello', $errors[2]);
        $this->assertStringContainsString('links to event:nowhere', $errors[3]);
        $this->assertSame(1, Entry::query()->count());
        $this->actingAs($admin)->get('/admin/content-types')->assertSee('Some things could not be imported');
    }

    public function test_export_and_import_in_the_terminal(): void
    {
        $this->site();
        User::factory()->create(['email' => 'boss@example.com']);
        $file = $this->tempDir.'/export.json';

        $this->artisan('zeems:content:export', ['types' => ['place'], '--out' => $file])
            ->expectsOutputToContain('1 content types and 1 entries')->assertSuccessful();
        $this->assertSame(['place'], array_column(json_decode(file_get_contents($file), true)['content_types'], 'handle'));

        Entry::query()->where('slug', 'the-park')->update(['title' => 'Old name']);
        $this->artisan('zeems:content:import', ['file' => $file, '--update-entries' => true, '--user' => 'boss@example.com'])->assertSuccessful();
        $this->assertSame('The Park', Entry::query()->where('slug', 'the-park')->value('title'));
        $this->artisan('zeems:content:import', ['file' => $this->tempDir.'/missing.json'])->assertFailed();
    }
}
