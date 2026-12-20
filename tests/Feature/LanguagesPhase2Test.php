<?php

namespace Tests\Feature;

use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Static\StaticSiteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Multilingual sites, phase 2: working with translations. */
class LanguagesPhase2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Zee', 'site.locale' => 'sv', 'static.auto_build' => false, 'site.languages' => [
            ['code' => 'sv', 'name' => 'Svenska', 'region' => 'sv-SE', 'prefix' => 'sv', 'published' => true],
            ['code' => 'en', 'name' => 'English', 'region' => 'en-GB', 'prefix' => 'en', 'published' => true],
        ]]);
        ContentType::flushCache();
    }

    private function page(string $title, string $slug, array $extra = []): Page
    {
        return Page::create($extra + [
            'title' => $title,
            'slug' => $slug,
            'status' => Page::STATUS_PUBLISHED,
            'blocks' => [['id' => 'a', 'type' => 'text', 'data' => ['markdown' => 'Om '.$title]]],
        ]);
    }

    private function translate(Page|Entry $source, string $code, string $title, string $slug, array $extra = []): Page|Entry
    {
        $copy = $source->newTranslation($code);
        $copy->fill($extra + ['title' => $title, 'slug' => $slug, 'status' => Page::STATUS_PUBLISHED])->save();

        return $copy;
    }

    public function test_a_translation_is_marked_when_its_source_changes(): void
    {
        $admin = User::factory()->create();
        $about = $this->page('Om oss', 'om-oss');
        $english = $this->translate($about, 'en', 'About us', 'about-us', [
            'blocks' => [['id' => 'a', 'type' => 'text', 'data' => ['markdown' => 'About us']]],
        ]);

        $this->assertFalse($english->isOutdated(), 'Translating the text does not make it outdated.');

        // Publishing or saving without changing the text does not count.
        $about->update(['status' => Page::STATUS_PUBLISHED, 'slug' => 'om']);
        $this->assertFalse($english->fresh()->isOutdated());

        $about->update(['blocks' => [
            ['id' => 'a', 'type' => 'text', 'data' => ['markdown' => 'Vi har öppet varje dag.']],
            ['id' => 'b', 'type' => 'heading', 'data' => ['text' => 'Hitta hit', 'level' => 2]],
        ], 'meta_description' => 'Ny beskrivning']);

        $english = $english->fresh();
        $this->assertTrue($english->isOutdated());
        $changes = $english->sourceChanges();
        $this->assertSame(['meta_description', 'block', 'block'], array_column($changes, 'part'));
        $this->assertSame('Om Om oss', $changes[1]['before']);
        $this->assertSame('Vi har öppet varje dag.', $changes[1]['after']);
        $this->assertSame('', $changes[2]['before']);

        $this->actingAs($admin)->get(route('admin.pages.edit', $english))->assertOk()
            ->assertSee('Källan på Svenska har ändrats')
            ->assertSee('Vi har öppet varje dag.');
        $this->actingAs($admin)->get('/admin/pages')->assertOk()->assertSee('Kan vara inaktuell');

        $this->actingAs($admin)->post(route('admin.pages.up-to-date', $english))->assertRedirect(route('admin.pages.edit', $english));
        $this->assertFalse($english->fresh()->isOutdated());
        $this->actingAs($admin)->get('/admin/pages')->assertOk()->assertDontSee('Kan vara inaktuell');
    }

    public function test_entries_ignore_shared_fields_when_comparing(): void
    {
        $type = ContentType::create(['handle' => 'event', 'name' => 'Evenemang', 'name_plural' => 'Evenemang', 'prefix' => 'evenemang', 'fields' => [
            ['key' => 'start', 'type' => 'date', 'label' => 'Start', 'shared' => true],
            ['key' => 'summary', 'type' => 'text', 'label' => 'Sammanfattning'],
        ]]);
        $concert = $type->entries()->create(['title' => 'Konsert', 'slug' => 'konsert', 'status' => Page::STATUS_PUBLISHED, 'fields' => ['start' => '2027-03-01', 'summary' => 'Musik']]);
        $english = $this->translate($concert, 'en', 'Concert', 'concert', ['fields' => ['start' => '2027-03-01', 'summary' => 'Music']]);

        $concert->update(['fields' => ['start' => '2027-04-01', 'summary' => 'Musik']]);
        $this->assertFalse($english->fresh()->isOutdated(), 'A shared field follows by itself.');

        $concert->update(['fields' => ['start' => '2027-04-01', 'summary' => 'Musik och dans']]);
        $this->assertTrue($english->fresh()->isOutdated());
        $this->assertSame([['part' => 'field', 'label' => 'summary', 'before' => 'Musik', 'after' => 'Musik och dans']], $english->fresh()->sourceChanges());
    }

    public function test_fields_choices_and_term_pages_are_translated(): void
    {
        $admin = User::factory()->create();
        $type = ContentType::create(['handle' => 'news', 'name' => 'Nyhet', 'name_plural' => 'Nyheter', 'prefix' => 'nyheter', 'fields' => [
            ['key' => 'category', 'type' => 'select', 'label' => 'Kategori', 'options' => ['press' => 'Pressmeddelanden', 'tips' => 'Tips'], 'segment' => 'kategori'],
            ['key' => 'summary', 'type' => 'text', 'label' => 'Sammanfattning'],
        ]]);

        $this->actingAs($admin)->get(route('admin.content-types.edit', $type))->assertOk()->assertSee('Fälten på English');
        $this->actingAs($admin)->put(route('admin.content-types.update', $type), [
            'name' => 'Nyhet', 'name_plural' => 'Nyheter', 'prefix' => 'nyheter',
            'fields' => [
                ['key' => 'category', 'type' => 'select', 'label' => 'Kategori', 'options' => "press|Pressmeddelanden\ntips|Tips", 'terms' => '1', 'segment' => 'kategori'],
                ['key' => 'summary', 'type' => 'text', 'label' => 'Sammanfattning'],
            ],
            'languages' => ['en' => [
                'prefix' => 'news', 'name' => 'Story', 'name_plural' => 'News',
                'fields' => [
                    'category' => ['label' => 'Category', 'segment' => 'category', 'options' => "press|Press releases\nunknown|Nope"],
                    'summary' => ['label' => 'Summary'],
                ],
            ]],
        ])->assertSessionHasNoErrors();

        $type = ContentType::query()->find($type->id);
        $this->assertSame(['label' => 'Category', 'segment' => 'category', 'options' => ['press' => 'Press releases']], $type->languages['en']['fields']['category']);

        $sv = $type->entries()->create(['title' => 'Nyhet', 'slug' => 'nyhet', 'status' => Page::STATUS_PUBLISHED, 'fields' => ['category' => 'press', 'summary' => 'Kort']]);
        $this->translate($sv->setRelation('contentType', $type), 'en', 'Story', 'story', ['fields' => ['category' => 'press', 'summary' => 'Short']]);

        $this->get('/en/news/category/press')->assertOk()->assertSee('Press releases')->assertSee('Story')->assertDontSee('Pressmeddelanden');
        $this->get('/nyheter/kategori/press')->assertOk()->assertSee('Pressmeddelanden')->assertSee('Nyhet');
        $this->get('/en/news/kategori/press')->assertNotFound();
        $this->get('/en/news/story')->assertOk()->assertSee('Summary')->assertSee('href="http://localhost:8000/en/news/category/press"', false);
        $this->assertSame('Kategori', $type->field('category', 'sv')->label);
        Languages::in('en', fn () => $this->assertSame('Category', $type->field('category')->label));

        // The same segment twice in a language is refused.
        $this->actingAs($admin)->put(route('admin.content-types.update', $type), [
            'name' => 'Nyhet', 'name_plural' => 'Nyheter', 'prefix' => 'nyheter',
            'fields' => [
                ['key' => 'category', 'type' => 'select', 'label' => 'Kategori', 'options' => 'press|Press', 'terms' => '1', 'segment' => 'kategori'],
                ['key' => 'tags', 'type' => 'tags', 'label' => 'Taggar', 'terms' => '1', 'segment' => 'taggar'],
            ],
            'languages' => ['en' => ['fields' => ['category' => ['segment' => 'topic'], 'tags' => ['segment' => 'topic']]]],
        ])->assertSessionHasErrors('languages.en.fields.tags.segment');
    }

    public function test_shared_fields_follow_the_main_language(): void
    {
        $admin = User::factory()->create();
        $type = ContentType::create(['handle' => 'event', 'name' => 'Evenemang', 'name_plural' => 'Evenemang', 'prefix' => 'evenemang', 'fields' => [
            ['key' => 'start', 'type' => 'date', 'label' => 'Start', 'shared' => true],
            ['key' => 'summary', 'type' => 'text', 'label' => 'Sammanfattning'],
        ]]);
        $concert = $type->entries()->create(['title' => 'Konsert', 'slug' => 'konsert', 'status' => Page::STATUS_PUBLISHED, 'fields' => ['start' => '2027-03-01', 'summary' => 'Musik']]);
        $english = $this->translate($concert, 'en', 'Concert', 'concert', ['fields' => ['start' => '2027-03-01', 'summary' => 'Music']]);

        // Saving the main language copies the date.
        $this->actingAs($admin)->put(route('admin.entries.update', [$type, $concert]), [
            'title' => 'Konsert', 'slug' => 'konsert', 'status' => Page::STATUS_PUBLISHED, 'fields' => ['start' => '2027-05-01', 'summary' => 'Musik'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['start' => '2027-05-01', 'summary' => 'Music'], $english->fresh()->fields);

        // The translation cannot change it.
        $this->actingAs($admin)->get(route('admin.entries.edit', [$type, $english]))->assertOk()->assertSee('Samma på alla språk: ändras på Svenska.');
        $this->actingAs($admin)->put(route('admin.entries.update', [$type, $english]), [
            'title' => 'Concert', 'slug' => 'concert', 'status' => Page::STATUS_PUBLISHED, 'fields' => ['start' => '2030-01-01', 'summary' => 'Live music'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['start' => '2027-05-01', 'summary' => 'Live music'], $english->fresh()->fields);
    }

    public function test_a_type_that_is_not_translated_shows_its_entries_in_every_language(): void
    {
        $admin = User::factory()->create();
        $team = ContentType::create(['handle' => 'person', 'name' => 'Medarbetare', 'name_plural' => 'Medarbetare', 'prefix' => 'medarbetare', 'fields' => [],
            'settings' => ['translatable' => false], 'languages' => ['en' => ['prefix' => 'team', 'name_plural' => 'Team']]]);
        $anna = $team->entries()->create(['title' => 'Anna', 'slug' => 'anna', 'status' => Page::STATUS_PUBLISHED, 'fields' => []]);

        $this->get('/team')->assertNotFound();
        $this->get('/en/team')->assertOk()->assertSee('Team')->assertSee('Anna')->assertSee('href="http://localhost:8000/en/team/anna"', false);
        $this->get('/en/team/anna')->assertOk()->assertSee('Anna')
            ->assertSee('<link rel="canonical" href="http://localhost:8000/medarbetare/anna">', false)
            ->assertDontSee('rel="alternate" hreflang', false);
        $this->get('/medarbetare/anna')->assertOk();

        // One list, no translating.
        $this->actingAs($admin)->get(route('admin.entries.index', $team))->assertOk()->assertDontSee(route('admin.entries.translate', [$team, $anna]), false);
        $this->actingAs($admin)->post(route('admin.entries.translate', [$team, $anna]), ['locale' => 'en'])->assertSessionHasErrors('locale');
        $this->assertSame(1, Entry::query()->count());

        // Only the main language's address is in the sitemap.
        $this->get('/sitemap.xml')->assertSee('/medarbetare/anna')->assertDontSee('/en/team/anna');

        // Static builds write it in every language.
        $out = app(StaticSiteBuilder::class)->build('https://zee.test')->path;
        $this->assertFileExists($out.'/en/team/anna/index.html');
        $this->assertFileExists($out.'/medarbetare/anna/index.html');
    }

    private function saveLanguages(User $admin, array $extra = []): void
    {
        $this->actingAs($admin)->put('/admin/languages', $extra + [
            'main' => 'sv',
            'languages' => [
                'sv' => ['name' => 'Svenska', 'region' => 'sv-SE', 'prefix' => 'sv'],
                'en' => ['name' => 'English', 'region' => 'en-GB', 'prefix' => 'en', 'published' => '1'],
            ],
            'site_name' => ['sv' => 'Zee', 'en' => ''],
            'site_tagline' => ['sv' => '', 'en' => ''],
        ])->assertSessionHasNoErrors();
    }

    public function test_languages_can_be_ordered(): void
    {
        $admin = User::factory()->create();
        $this->page('Om oss', 'om-oss');

        $this->actingAs($admin)->post(route('admin.languages.move', 'en'), ['direction' => 'up'])->assertRedirect('/admin/languages');

        $this->assertSame(['en', 'sv'], array_keys(Languages::all()));
        $this->assertSame('sv', Languages::defaultCode(), 'The order does not change the main language.');
        $this->get('/om-oss')->assertOk();
        $this->assertMatchesRegularExpression('/English.*Svenska/s', $this->get('/om-oss')->getContent());
    }

    public function test_every_language_can_have_a_prefix(): void
    {
        $admin = User::factory()->create();
        $home = $this->page('Hem', 'hem', ['is_home' => true]);
        $about = $this->page('Om oss', 'om-oss');
        $this->translate($home, 'en', 'Home', 'home');
        $this->translate($about, 'en', 'About us', 'about-us');

        $this->saveLanguages($admin, ['prefix_main' => '1']);

        $this->assertSame('/sv/om-oss', $about->fresh()->path());
        $this->assertSame('/sv', $home->fresh()->path());
        $this->get('/sv/om-oss')->assertOk()->assertSee('Om oss');
        $this->get('/sv')->assertOk()->assertSee('<h1>Hem</h1>', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="http://localhost:8000">', false);
        $this->get('/om-oss')->assertRedirect('/sv/om-oss');

        // "/" sends visitors to their language.
        $this->withHeaders(['Accept-Language' => 'en-GB,en;q=0.9'])->get('/')->assertRedirect('/en')->assertHeader('Vary', 'Accept-Language');
        $this->withHeaders(['Accept-Language' => 'sv'])->get('/')->assertRedirect('/sv');
        $this->withHeaders(['Accept-Language' => 'fi'])->get('/')->assertRedirect('/sv');

        // A static site lets them choose.
        $out = app(StaticSiteBuilder::class)->build('https://zee.test')->path;
        $choice = file_get_contents($out.'/index.html');
        $this->assertStringContainsString('href="https://zee.test/en"', $choice);
        $this->assertStringContainsString('href="https://zee.test/sv"', $choice);
        $this->assertFileExists($out.'/sv/index.html');
        $this->assertFileExists($out.'/sv/om-oss/index.html');

        // And back.
        $this->saveLanguages($admin, ['prefix_main' => '0']);
        $this->get('/om-oss')->assertOk();
        $this->get('/sv/om-oss')->assertRedirect('/om-oss');
    }

    public function test_a_user_can_be_limited_to_some_languages(): void
    {
        $admin = User::factory()->create();
        $translator = User::factory()->create(['role' => 'editor']);
        $about = $this->page('Om oss', 'om-oss');
        $english = $this->translate($about, 'en', 'About us', 'about-us');

        $this->actingAs($admin)->get(route('admin.users.edit', $translator))->assertOk()->assertSee('name="languages[]"', false);
        $this->actingAs($admin)->put(route('admin.users.update', $translator), [
            'name' => $translator->name, 'email' => $translator->email, 'role' => 'editor', 'languages' => ['en'],
        ])->assertSessionHasNoErrors();
        $translator = $translator->fresh();
        $this->assertSame(['en'], $translator->languages);

        // English, yes; Swedish, read only.
        $this->actingAs($translator)->get('/admin/pages')->assertOk()->assertSee('About us');
        $this->actingAs($translator)->get(route('admin.pages.edit', $english))->assertOk();
        $this->actingAs($translator)->get(route('admin.pages.edit', $about))->assertForbidden();
        $this->actingAs($translator)->post('/admin/pages', ['locale' => 'sv', 'title' => 'Ny', 'status' => Page::STATUS_DRAFT, 'blocks' => '[]'])
            ->assertSessionHasErrors('locale');
        $this->actingAs($translator)->post('/admin/pages', ['locale' => 'en', 'title' => 'New', 'status' => Page::STATUS_DRAFT, 'blocks' => '[]'])
            ->assertSessionHasNoErrors();

        // Translating into Swedish is not theirs either.
        $new = Page::query()->where('title', 'New')->firstOrFail();
        $this->actingAs($translator)->post(route('admin.pages.translate', $new), ['locale' => 'sv'])->assertSessionHasErrors('locale');

        // Every language again: no list.
        $this->actingAs($admin)->put(route('admin.users.update', $translator), [
            'name' => $translator->name, 'email' => $translator->email, 'role' => 'editor', 'languages' => ['sv', 'en'],
        ]);
        $this->assertNull($translator->fresh()->languages);
    }
}
