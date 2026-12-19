<?php

namespace Tests\Feature;

use App\Content\Exporter;
use App\Content\Importer;
use App\Content\Presets;
use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Models\User;
use App\Static\StaticSiteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LanguagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Zee', 'site.locale' => 'sv', 'site.url' => 'https://zee.test', 'static.auto_build' => false]);
        ContentType::flushCache();
    }

    private function addEnglish(bool $published = true): void
    {
        Setting::put(['site.languages' => [
            ['code' => 'sv', 'name' => 'Svenska', 'region' => 'sv-SE', 'prefix' => 'sv', 'published' => true],
            ['code' => 'en', 'name' => 'English', 'region' => 'en-GB', 'prefix' => 'en', 'published' => $published],
        ]]);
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

    private function translate(Page|Entry $source, string $code, string $title, string $slug): Page|Entry
    {
        $copy = $source->newTranslation($code);
        $copy->fill(['title' => $title, 'slug' => $slug, 'status' => Page::STATUS_PUBLISHED])->save();

        return $copy;
    }

    public function test_a_site_with_one_language_has_no_prefixes_hreflang_or_switcher(): void
    {
        $page = $this->page('Om oss', 'om-oss');

        $this->assertFalse(Languages::isMultilingual());
        $this->assertSame('sv', $page->locale);
        $this->assertNotNull($page->translation_group);
        $this->assertSame('/om-oss', $page->path());

        $this->get('/om-oss')->assertOk()
            ->assertSee('<html lang="sv">', false)
            ->assertSee('<meta property="og:locale" content="sv_SE">', false)
            ->assertDontSee('hreflang', false)
            ->assertDontSee('language-switcher', false);

        $this->get('/sitemap.xml')->assertOk()->assertDontSee('xhtml', false);
    }

    public function test_pages_have_an_address_and_a_home_page_per_language(): void
    {
        $this->addEnglish();
        $home = $this->page('Hem', 'hem', ['is_home' => true]);
        $about = $this->page('Om oss', 'om-oss');
        $englishHome = $this->translate($home, 'en', 'Home', 'home');
        $this->translate($about, 'en', 'About us', 'about-us');

        $this->assertTrue($englishHome->fresh()->is_home);
        $this->assertTrue($home->fresh()->is_home, 'Each language keeps its own home page.');
        $this->assertSame('/en', $englishHome->path());

        $this->get('/')->assertOk()->assertSee('<h1>Hem</h1>', false);
        $this->get('/en')->assertOk()->assertSee('<h1>Home</h1>', false)->assertSee('<html lang="en">', false);
        $this->get('/en/about-us')->assertOk()->assertSee('About us')
            ->assertSee('<meta property="og:locale" content="en_GB">', false)
            ->assertSee('<meta property="og:locale:alternate" content="sv_SE">', false);
        $this->get('/om-oss')->assertOk()->assertSee('Om oss');

        // Each address belongs to one language.
        $this->get('/en/om-oss')->assertNotFound();
        $this->get('/about-us')->assertNotFound();
        $this->get('/EN/About-Us')->assertRedirect('/en/about-us');
        $this->get('/en/home')->assertRedirect('/en');
    }

    public function test_the_same_slug_can_be_used_in_every_language(): void
    {
        $this->addEnglish();
        $sv = $this->page('Kontakt', 'kontakt');
        $en = $this->translate($sv, 'en', 'Kontakt', 'kontakt');

        $this->assertSame('/en/kontakt', $en->path());
        $this->assertSame('kontakt-2', Page::uniqueSlug('Kontakt', null, 'sv'));
        $this->assertSame('kontakt-2', Page::uniqueSlug('Kontakt', null, 'en'));
        $this->assertSame('de', Page::uniqueSlug('De', null, 'de'), 'An unknown language counts as the main one.');
        $this->assertSame('en-2', Page::uniqueSlug('En', null, 'sv'), 'The main language cannot take another language\'s prefix.');
    }

    public function test_head_has_hreflang_for_every_published_translation(): void
    {
        $this->addEnglish();
        $about = $this->page('Om oss', 'om-oss');
        $this->translate($about, 'en', 'About us', 'about-us');

        $response = $this->get('/om-oss')->assertOk();
        $response->assertSee('<link rel="alternate" hreflang="sv-SE" href="http://localhost:8000/om-oss">', false)
            ->assertSee('<link rel="alternate" hreflang="en-GB" href="http://localhost:8000/en/about-us">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="http://localhost:8000/om-oss">', false);

        // Both languages point to each other.
        $this->get('/en/about-us')->assertSee('<link rel="alternate" hreflang="sv-SE" href="http://localhost:8000/om-oss">', false);

        // A draft translation is not an alternate.
        $draft = $this->page('Priser', 'priser');
        $draft->newTranslation('en')->fill(['title' => 'Prices', 'slug' => 'prices'])->save();
        $this->get('/priser')->assertOk()->assertDontSee('rel="alternate" hreflang', false);
    }

    public function test_the_language_switcher_links_to_translations_or_the_language_home(): void
    {
        $this->addEnglish();
        $about = $this->page('Om oss', 'om-oss');
        $this->translate($about, 'en', 'About us', 'about-us');
        $this->page('Bara svenska', 'bara-svenska');

        $this->get('/om-oss')->assertOk()
            ->assertSee('class="language-switcher"', false)
            ->assertSee('<a href="http://localhost:8000/en/about-us" hreflang="en-GB" lang="en" >English</a>', false);

        $this->get('/bara-svenska')->assertOk()
            ->assertSee('<a href="http://localhost:8000/en" hreflang="en-GB" lang="en" >English</a>', false);
    }

    public function test_menu_name_and_tagline_follow_the_language(): void
    {
        $this->addEnglish();
        Setting::put(['site.tagline' => 'Svensk slogan', 'site.name.en' => 'Zee International', 'site.tagline.en' => 'English tagline']);
        $about = $this->page('Om oss', 'om-oss');
        $this->translate($about, 'en', 'About us', 'about-us');
        $this->page('Kontakt', 'kontakt');

        $this->get('/en/about-us')->assertOk()
            ->assertSee('Zee International')
            ->assertSee('href="http://localhost:8000/en"', false)
            ->assertDontSee('Kontakt');

        $this->get('/')->assertOk()->assertSee('Svensk slogan')->assertSee('Kontakt');
        $this->get('/en')->assertOk()->assertSee('English tagline');
    }

    public function test_an_unpublished_language_is_only_shown_to_staff(): void
    {
        $this->addEnglish(published: false);
        $about = $this->page('Om oss', 'om-oss');
        $this->translate($about, 'en', 'About us', 'about-us');

        $this->get('/en/about-us')->assertNotFound();
        $this->get('/om-oss')->assertOk()->assertDontSee('rel="alternate" hreflang', false)->assertDontSee('language-switcher', false);
        $this->get('/sitemap.xml')->assertDontSee('about-us');

        $this->actingAs(User::factory()->create())->get('/en/about-us')->assertOk()->assertSee('About us');
    }

    public function test_entries_archives_and_feeds_per_language(): void
    {
        $this->addEnglish();
        $type = ContentType::create(['prefix' => 'nyheter', 'name' => 'Nyhet', 'name_plural' => 'Nyheter', 'languages' => ['en' => ['prefix' => 'news', 'name' => 'Article', 'name_plural' => 'News']]] + Presets::all()['post']);
        $type->update(['settings' => ['feed' => true] + (array) $type->settings]);
        $prefix = $type->prefix;
        $sv = $type->entries()->create(['title' => 'Nyhet', 'slug' => 'nyhet', 'status' => Page::STATUS_PUBLISHED, 'fields' => []]);
        $type->entries()->create(['title' => 'Bara svensk', 'slug' => 'bara-svensk', 'status' => Page::STATUS_PUBLISHED, 'fields' => []]);
        $en = $this->translate($sv, 'en', 'Story', 'story');

        $this->assertSame('/en/news/story', $en->path());
        $this->assertSame('/'.$prefix.'/nyhet', $sv->path());

        $this->get('/en/news/story')->assertOk()->assertSee('Story')
            ->assertSee('hreflang="sv-SE" href="http://localhost:8000/'.$prefix.'/nyhet"', false);
        $this->get('/en/news')->assertOk()->assertSee('Story')->assertSee('News')->assertDontSee('Bara svensk');
        $this->get('/'.$prefix)->assertOk()->assertSee('Nyhet')->assertSee('Bara svensk')->assertDontSee('Story');
        $this->get('/en/'.$prefix.'/story')->assertNotFound();
        $this->get('/en/news/feed.xml')->assertOk()->assertSee('<language>en</language>', false)->assertSee('Story')->assertDontSee('Nyhet');

        // A page in English can use the Swedish prefix, but not the English one.
        $this->assertSame($prefix, Page::uniqueSlug($prefix, null, 'en'));
        $this->assertSame('news-2', Page::uniqueSlug('news', null, 'en'));
    }

    public function test_relation_fields_show_the_translation_in_the_same_language(): void
    {
        $this->addEnglish();
        $places = ContentType::create(Presets::all()['place'] ?? [
            'handle' => 'place', 'name' => 'Plats', 'name_plural' => 'Platser', 'prefix' => 'platser', 'fields' => [['key' => 'city', 'type' => 'text', 'label' => 'Stad']],
        ]);
        $events = ContentType::create([
            'handle' => 'event', 'name' => 'Evenemang', 'name_plural' => 'Evenemang', 'prefix' => 'evenemang',
            'fields' => [['key' => 'place', 'type' => 'entry', 'label' => 'Plats', 'target' => $places->handle]],
        ]);
        $hall = $places->entries()->create(['title' => 'Konserthuset', 'slug' => 'konserthuset', 'status' => Page::STATUS_PUBLISHED, 'fields' => []]);
        $this->translate($hall, 'en', 'Concert Hall', 'concert-hall');
        $concert = $events->entries()->create(['title' => 'Konsert', 'slug' => 'konsert', 'status' => Page::STATUS_PUBLISHED, 'fields' => ['place' => $hall->id]]);
        $englishConcert = $this->translate($concert, 'en', 'Concert', 'concert');

        $this->assertSame($hall->id, $englishConcert->field('place'), 'A translation keeps its source\'s links.');

        $this->get($englishConcert->path())->assertOk()->assertSee('Concert Hall')->assertDontSee('Konserthuset');
        $this->get($concert->path())->assertOk()->assertSee('Konserthuset');

        // The place lists the event in its own language.
        $englishHall = $hall->translation('en');
        Languages::in('en', fn () => $this->assertSame(['Concert'], $englishHall->linkedFrom()->pluck('title')->all()));
    }

    public function test_changing_a_slug_redirects_within_the_language(): void
    {
        $this->addEnglish();
        $about = $this->page('Om oss', 'om-oss');
        $en = $this->translate($about, 'en', 'About us', 'about-us');

        $en->update(['slug' => 'about']);

        $this->assertNotNull(Redirect::findFor('/en/about-us'));
        $this->get('/en/about-us')->assertRedirect('/en/about');
    }

    public function test_the_sitemap_lists_every_language_with_alternates(): void
    {
        $this->addEnglish();
        $about = $this->page('Om oss', 'om-oss');
        $this->translate($about, 'en', 'About us', 'about-us');

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('xmlns:xhtml="http://www.w3.org/1999/xhtml"', false)
            ->assertSee('<loc>http://localhost:8000/en/about-us</loc>', false)
            ->assertSee('<xhtml:link rel="alternate" hreflang="en-GB" href="http://localhost:8000/en/about-us"/>', false)
            ->assertSee('<xhtml:link rel="alternate" hreflang="sv-SE" href="http://localhost:8000/om-oss"/>', false)
            ->assertSee('<xhtml:link rel="alternate" hreflang="x-default" href="http://localhost:8000/om-oss"/>', false);
    }

    public function test_static_builds_write_every_published_language(): void
    {
        $this->addEnglish();
        $home = $this->page('Hem', 'hem', ['is_home' => true]);
        $this->translate($home, 'en', 'Home', 'home');
        $about = $this->page('Om oss', 'om-oss');
        $this->translate($about, 'en', 'About us', 'about-us');

        $result = app(StaticSiteBuilder::class)->build();
        $out = $result->path;

        $this->assertFileExists($out.'/index.html');
        $this->assertFileExists($out.'/en/index.html');
        $this->assertFileExists($out.'/en/about-us/index.html');
        $this->assertStringContainsString('<html lang="en">', file_get_contents($out.'/en/about-us/index.html'));
        $this->assertStringContainsString('<html lang="sv">', file_get_contents($out.'/om-oss/index.html'));
        $this->assertStringContainsString('https://zee.test/en/about-us', file_get_contents($out.'/om-oss/index.html'));
    }

    public function test_an_administrator_adds_publishes_and_removes_a_language(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/admin/languages')->assertOk()->assertSee('Svenska');

        $this->actingAs($admin)->post('/admin/languages', ['code' => 'de'])->assertRedirect('/admin/languages');
        $german = Languages::find('de');
        $this->assertSame('Deutsch', $german->name);
        $this->assertSame('de-DE', $german->hreflang());
        $this->assertFalse($german->published, 'A new language starts unpublished.');

        // A prefix that is a page in the main language is refused.
        $this->page('Fr', 'fr');
        $this->actingAs($admin)->post('/admin/languages', ['code' => 'fr'])->assertSessionHasErrors('prefix');
        $this->actingAs($admin)->post('/admin/languages', ['code' => 'de'])->assertSessionHasErrors('code');

        $this->actingAs($admin)->put('/admin/languages', [
            'main' => 'sv',
            'languages' => [
                'sv' => ['name' => 'Svenska', 'region' => 'sv-SE', 'prefix' => 'sv'],
                'de' => ['name' => 'Deutsch', 'region' => 'de-AT', 'prefix' => 'deutsch', 'published' => '1'],
            ],
            'site_name' => ['sv' => 'Zee', 'de' => 'Zee auf Deutsch'],
            'site_tagline' => ['sv' => '', 'de' => ''],
        ])->assertRedirect('/admin/languages');

        $german = Languages::find('de');
        $this->assertTrue($german->published);
        $this->assertSame('deutsch', $german->prefix);
        $this->assertSame('de-AT', $german->hreflang());
        $this->assertSame('Zee auf Deutsch', Languages::setting('site.name', null, 'de'));

        $page = $this->page('Om oss', 'om-oss');
        $this->translate($page, 'de', 'Über uns', 'ueber-uns');
        $this->actingAs($admin)->delete('/admin/languages/de')->assertSessionHasErrors('language');
        $this->assertNotNull(Languages::find('de'));

        Page::query()->where('locale', 'de')->delete();
        $this->actingAs($admin)->delete('/admin/languages/de')->assertRedirect('/admin/languages');
        $this->assertNull(Languages::find('de'));
        $this->actingAs($admin)->delete('/admin/languages/sv')->assertSessionHasErrors('language');
    }

    public function test_editors_cannot_manage_languages(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);

        $this->actingAs($editor)->get('/admin/languages')->assertForbidden();
    }

    public function test_changing_the_main_language_moves_addresses_and_adds_redirects(): void
    {
        $this->addEnglish();
        Setting::put(['site.name.en' => 'Zee in English']);
        $type = ContentType::create(['handle' => 'news', 'name' => 'Nyhet', 'name_plural' => 'Nyheter', 'prefix' => 'nyheter', 'fields' => [],
            'languages' => ['en' => ['prefix' => 'news', 'name' => 'Story', 'name_plural' => 'Stories']]]);
        $about = $this->page('Om oss', 'om-oss');
        $this->translate($about, 'en', 'About us', 'about-us');
        $entry = $type->entries()->create(['title' => 'Nyhet', 'slug' => 'nyhet', 'status' => Page::STATUS_PUBLISHED, 'fields' => []]);
        $this->translate($entry, 'en', 'Story', 'story');

        $this->actingAs(User::factory()->create())->put('/admin/languages', [
            'main' => 'en',
            'languages' => [
                'sv' => ['name' => 'Svenska', 'region' => 'sv-SE', 'prefix' => 'sv', 'published' => '1'],
                'en' => ['name' => 'English', 'region' => 'en-GB', 'prefix' => 'en', 'published' => '1'],
            ],
            'site_name' => ['sv' => 'Zee', 'en' => 'Zee in English'],
            'site_tagline' => ['sv' => '', 'en' => ''],
        ])->assertRedirect('/admin/languages');

        $this->assertSame('en', Languages::defaultCode());
        $this->assertSame('Zee in English', Setting::get('site.name'));
        $this->assertSame('Zee', Setting::get('site.name.sv'));

        $type = ContentType::query()->find($type->id);
        $this->assertSame('news', $type->prefix);
        $this->assertSame('nyheter', $type->prefixFor('sv'));

        $this->get('/about-us')->assertOk()->assertSee('About us');
        $this->get('/sv/om-oss')->assertOk()->assertSee('Om oss');
        $this->get('/news/story')->assertOk();
        $this->get('/sv/nyheter/nyhet')->assertOk();

        // The old addresses redirect.
        $this->get('/om-oss')->assertRedirect('/sv/om-oss');
        $this->get('/en/about-us')->assertRedirect('/about-us');
        $this->get('/en/news/story')->assertRedirect('/news/story');
        $this->get('/nyheter/nyhet')->assertRedirect('/sv/nyheter/nyhet');
    }

    public function test_translating_a_page_in_the_admin(): void
    {
        $this->addEnglish();
        $author = User::factory()->create(['role' => 'author']);
        $page = $this->page('Om oss', 'om-oss');

        $this->actingAs($author)->get('/admin/pages')->assertOk()
            ->assertSee('English')
            ->assertSee(route('admin.pages.translate', $page), false);

        $response = $this->actingAs($author)->post(route('admin.pages.translate', $page), ['locale' => 'en']);
        $translation = Page::query()->where('locale', 'en')->firstOrFail();
        $response->assertRedirect(route('admin.pages.edit', $translation));

        $this->assertSame($page->translation_group, $translation->translation_group);
        $this->assertSame($page->id, $translation->translated_from_id);
        $this->assertSame(Page::STATUS_DRAFT, $translation->status);
        $this->assertSame($author->id, $translation->author_id);
        $this->assertSame('om-oss', $translation->slug);
        $this->assertSame($page->blocks, $translation->blocks);

        $this->actingAs($author)->get(route('admin.pages.edit', $translation))->assertOk()
            ->assertSee('http://localhost:8000/en/', false)
            ->assertSee(route('admin.pages.edit', $page), false);

        // Once more goes to the translation that exists.
        $this->actingAs($author)->post(route('admin.pages.translate', $page), ['locale' => 'en'])
            ->assertRedirect(route('admin.pages.edit', $translation));
        $this->assertSame(1, Page::query()->where('locale', 'en')->count());

        $this->actingAs($author)->put(route('admin.pages.update', $translation), [
            'title' => 'About us', 'slug' => 'about-us', 'status' => Page::STATUS_REVIEW, 'blocks' => '[]',
        ])->assertSessionHasNoErrors();
        $this->assertSame('about-us', $translation->fresh()->slug);

        // The list per language.
        $this->actingAs($author)->get('/admin/pages?locale=en')->assertOk()->assertSee('About us')->assertDontSee('>Om oss<', false);
    }

    public function test_a_new_page_can_be_written_in_another_language(): void
    {
        $this->addEnglish();
        $admin = User::factory()->create();
        $this->page('Kontakt', 'kontakt');

        $this->actingAs($admin)->get('/admin/pages/create?locale=en')->assertOk()->assertSee('name="locale" value="en"', false);
        $this->actingAs($admin)->post('/admin/pages', [
            'locale' => 'en', 'title' => 'Kontakt', 'status' => Page::STATUS_PUBLISHED, 'blocks' => '[]',
        ])->assertSessionHasNoErrors();

        $page = Page::query()->where('locale', 'en')->firstOrFail();
        $this->assertSame('kontakt', $page->slug, 'The same address is free in another language.');
        $this->get('/en/kontakt')->assertOk();

        // A page in the main language cannot take a language's prefix.
        $this->actingAs($admin)->post('/admin/pages', ['title' => 'En', 'slug' => 'en', 'status' => Page::STATUS_DRAFT, 'blocks' => '[]'])
            ->assertSessionHasErrors('slug');
    }

    public function test_translating_an_entry_in_the_admin(): void
    {
        $this->addEnglish();
        $admin = User::factory()->create();
        $type = ContentType::create(['handle' => 'news', 'name' => 'Nyhet', 'name_plural' => 'Nyheter', 'prefix' => 'nyheter', 'fields' => []]);
        $entry = $type->entries()->create(['title' => 'Nyhet', 'slug' => 'nyhet', 'status' => Page::STATUS_PUBLISHED, 'fields' => []]);

        $this->actingAs($admin)->get(route('admin.entries.index', $type))->assertOk()->assertSee(route('admin.entries.translate', [$type, $entry]), false);
        $this->actingAs($admin)->post(route('admin.entries.translate', [$type, $entry]), ['locale' => 'en'])->assertRedirect();

        $translation = Entry::query()->where('locale', 'en')->firstOrFail();
        $this->assertSame($entry->translation_group, $translation->translation_group);
        $this->assertSame('/en/nyheter/nyhet', $translation->path());

        // The type gets an English address and name.
        $this->actingAs($admin)->put(route('admin.content-types.update', $type), [
            'name' => 'Nyhet', 'name_plural' => 'Nyheter', 'prefix' => 'nyheter', 'fields' => [],
            'languages' => ['en' => ['prefix' => 'news', 'name' => 'Story', 'name_plural' => 'Stories']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('/en/news/nyhet', $translation->fresh()->path());
        $this->assertNotNull(Redirect::findFor('/en/nyheter/nyhet'), 'The old English address redirects.');
        $this->actingAs($admin)->get(route('admin.entries.edit', [$type, $translation]))->assertOk()->assertSee('http://localhost:8000/en/news/', false);
    }

    public function test_the_admin_follows_each_users_own_language(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/admin/account')->assertOk()->assertSee('Mitt konto');

        $this->actingAs($admin)->put('/admin/account', ['name' => $admin->name, 'email' => $admin->email, 'locale' => 'en'])->assertSessionHasNoErrors();
        $this->assertSame('en', $admin->fresh()->locale);

        $this->actingAs($admin->fresh())->get('/admin/account')->assertOk()->assertSee('My account');
        // The site stays in its own language.
        $this->page('Om oss', 'om-oss');
        $this->actingAs($admin->fresh())->get('/om-oss')->assertOk()->assertSee('<html lang="sv">', false);

        $this->actingAs($admin)->put('/admin/account', ['name' => $admin->name, 'email' => $admin->email, 'locale' => 'xx'])->assertSessionHasErrors('locale');
    }

    public function test_export_and_import_keep_languages_and_translations(): void
    {
        $this->addEnglish();
        $admin = User::factory()->create();
        $places = ContentType::create(['handle' => 'place', 'name' => 'Plats', 'name_plural' => 'Platser', 'prefix' => 'platser', 'fields' => [],
            'languages' => ['en' => ['prefix' => 'places', 'name_plural' => 'Places']]]);
        $events = ContentType::create(['handle' => 'event', 'name' => 'Evenemang', 'name_plural' => 'Evenemang', 'prefix' => 'evenemang',
            'fields' => [['key' => 'place', 'type' => 'entry', 'label' => 'Plats', 'target' => 'place']]]);
        $hall = $places->entries()->create(['title' => 'Hallen', 'slug' => 'hallen', 'status' => Page::STATUS_PUBLISHED, 'fields' => []]);
        $englishHall = $this->translate($hall, 'en', 'The Hall', 'the-hall');
        $events->entries()->create(['locale' => 'en', 'title' => 'Concert', 'slug' => 'concert', 'status' => Page::STATUS_PUBLISHED, 'fields' => ['place' => $englishHall->id]]);

        $data = Exporter::export();
        $this->assertSame(['en' => ['prefix' => 'places', 'name_plural' => 'Places']], $data['content_types'][0]['languages']);
        $concert = collect($data['entries'])->firstWhere('slug', 'concert');
        $this->assertSame('en', $concert['locale']);
        $this->assertSame('place:the-hall@en', $concert['fields']['place']);

        // Into an empty site with the same languages.
        Entry::query()->delete();
        ContentType::query()->delete();
        ContentType::flushCache();
        $report = (new Importer($admin))->import($data);

        $this->assertSame([], $report['errors']);
        $hall = Entry::query()->where('slug', 'hallen')->firstOrFail();
        $englishHall = Entry::query()->where('slug', 'the-hall')->firstOrFail();
        $this->assertSame('en', $englishHall->locale);
        $this->assertSame($hall->translation_group, $englishHall->translation_group, 'Translations stay linked.');
        $this->assertSame($englishHall->id, Entry::query()->where('slug', 'concert')->first()->field('place'));
        $this->assertSame('/en/places/the-hall', $englishHall->path());

        // A site without English skips the English entries.
        Entry::query()->delete();
        Setting::put(['site.languages' => []]);
        $report = (new Importer($admin, updateTypes: true))->import($data);
        $this->assertSame(1, $report['entries_created']);
        $this->assertCount(2, $report['errors']);
    }
}
