<?php

namespace Tests\Feature;

use App\Languages\Languages;
use App\Languages\Xliff;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Static\Deploy\Deployer;
use App\Static\Deploy\FilesystemTarget;
use App\Static\Deploy\Target;
use App\Static\StaticSite;
use App\Static\StaticSiteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Tests\TestCase;

/** Multilingual sites, phase 3: larger sites. */
class LanguagesPhase3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Zee', 'site.locale' => 'sv', 'site.url' => 'https://zee.se', 'static.auto_build' => false, 'site.languages' => [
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

    private function saveLanguages(User $admin, array $en): void
    {
        $this->actingAs($admin)->put('/admin/languages', [
            'main' => 'sv',
            'languages' => [
                'sv' => ['name' => 'Svenska', 'region' => 'sv-SE', 'prefix' => 'sv'],
                'en' => $en + ['name' => 'English', 'region' => 'en-GB', 'prefix' => 'en', 'published' => '1'],
            ],
            'site_name' => ['sv' => 'Zee', 'en' => ''],
            'site_tagline' => ['sv' => '', 'en' => ''],
        ])->assertSessionHasNoErrors();
    }

    public function test_a_language_can_have_its_own_domain(): void
    {
        $admin = User::factory()->create();
        $home = $this->page('Hem', 'hem', ['is_home' => true]);
        $about = $this->page('Om oss', 'om-oss');
        $this->translate($home, 'en', 'Home', 'home');
        $english = $this->translate($about, 'en', 'About us', 'about-us');

        $this->saveLanguages($admin, ['domain' => 'Zee.co.uk/']);

        $language = Languages::find('en');
        $this->assertSame('https://zee.co.uk', $language->domain);
        $this->assertFalse($language->hasPrefix);
        $this->assertSame('/about-us', $english->fresh()->path());
        $this->assertSame('https://zee.co.uk/about-us', $english->fresh()->url());

        // The domain serves the language at the root.
        $this->get('https://zee.co.uk/about-us')->assertOk()->assertSee('<h1>About us</h1>', false)
            ->assertSee('<link rel="alternate" hreflang="sv-SE" href="https://zee.se/om-oss">', false)
            ->assertSee('<link rel="alternate" hreflang="en-GB" href="https://zee.co.uk/about-us">', false);
        $this->get('https://zee.co.uk/')->assertOk()->assertSee('<h1>Home</h1>', false);
        $this->get('https://zee.co.uk/om-oss')->assertNotFound();

        // The main site links to it, and the old address redirects there.
        $this->get('https://zee.se/om-oss')->assertOk()->assertSee('href="https://zee.co.uk/about-us"', false);
        $this->get('https://zee.se/en/about-us')->assertRedirect('https://zee.co.uk/about-us');

        // Each site has its own sitemap.
        $this->get('https://zee.co.uk/sitemap.xml')->assertOk()->assertSee('<loc>https://zee.co.uk/about-us</loc>', false)->assertDontSee('<loc>https://zee.se/om-oss</loc>', false);
        $this->get('https://zee.se/sitemap.xml')->assertOk()->assertSee('<loc>https://zee.se/om-oss</loc>', false)->assertDontSee('<loc>https://zee.co.uk/about-us</loc>', false);

        // The main site's own address, or a domain twice, is refused.
        $this->actingAs($admin)->put('/admin/languages', [
            'main' => 'sv',
            'languages' => ['sv' => ['name' => 'Svenska'], 'en' => ['name' => 'English', 'domain' => 'https://zee.se']],
        ])->assertSessionHasErrors('languages.en.domain');
    }

    public function test_static_builds_make_a_site_for_each_domain_and_deploy_it(): void
    {
        $admin = User::factory()->create();
        $about = $this->page('Om oss', 'om-oss');
        $this->translate($about, 'en', 'About us', 'about-us');
        Setting::put(['site.mode' => 'static']);
        $this->saveLanguages($admin, ['domain' => 'https://zee.co.uk', 'deploy_target' => '/var/www/zee.co.uk']);

        $result = app(StaticSiteBuilder::class)->build('https://zee.se');

        $main = StaticSite::outputPath();
        $english = StaticSite::outputPath('zee.co.uk');
        $this->assertSame(['zee.co.uk' => $english], $result->sites);
        $this->assertFileExists($main.'/om-oss/index.html');
        // The old address only forwards to the domain.
        $this->assertStringNotContainsString('<h1>About us</h1>', file_get_contents($main.'/en/about-us/index.html'));
        $this->assertStringContainsString('https://zee.co.uk/about-us', file_get_contents($main.'/en/about-us/index.html'));
        $this->assertFileExists($english.'/about-us/index.html');
        $this->assertFileExists($english.'/sitemap.xml');
        $this->assertStringContainsString('href="https://zee.se/om-oss"', file_get_contents($english.'/about-us/index.html'));
        $this->assertStringContainsString('<loc>https://zee.co.uk/about-us</loc>', file_get_contents($english.'/sitemap.xml'));
        $this->assertStringContainsString('href="https://zee.co.uk/about-us"', file_get_contents($main.'/om-oss/index.html'));

        // Sent to the same server, in the domain's own folder.
        $remote = $this->tempDir.'/remote';
        mkdir($remote.'/main', 0777, true);
        mkdir($remote.'/var/www/zee.co.uk', 0777, true);
        $deployer = new class($remote) extends Deployer
        {
            public array $made = [];

            public function __construct(private string $remote) {}

            public function type(): ?string
            {
                return 'ftp';
            }

            public function make(?string $type = null, array $override = []): Target
            {
                $root = $this->remote.($override['root'] ?? '/main');
                $this->made[] = $root;

                return new FilesystemTarget(fn () => new Filesystem(new LocalFilesystemAdapter($root)), 'test');
            }
        };
        $deployer->deploy();

        $this->assertFileExists($remote.'/main/om-oss/index.html');
        $this->assertFileExists($remote.'/var/www/zee.co.uk/about-us/index.html');
        $this->assertTrue(Setting::get('deploy.last')['domains']['zee.co.uk']['ok']);
    }

    /** A translation agency's work: every <source> gets a <target>. */
    private static function translateXliff(string $xml, array $texts): string
    {
        $dom = new \DOMDocument;
        $dom->loadXML($xml);

        foreach ($dom->getElementsByTagName('trans-unit') as $unit) {
            $source = $unit->getElementsByTagName('source')->item(0)->textContent;
            foreach ($unit->getElementsByTagName('target') as $old) {
                $unit->removeChild($old);
            }
            $target = $dom->createElementNS(Xliff::NS, 'target');
            $target->appendChild($dom->createTextNode($texts[$source] ?? 'EN: '.$source));
            $unit->appendChild($target);
        }

        return $dom->saveXML();
    }

    public function test_translations_go_to_an_agency_and_back_as_xliff(): void
    {
        $admin = User::factory()->create();
        $about = $this->page('Om oss', 'om-oss', [
            'meta_description' => 'Vi är ett kafé.',
            'blocks' => [
                ['id' => 'a', 'type' => 'text', 'data' => ['markdown' => 'Vi bakar **bröd**.']],
                ['id' => 'b', 'type' => 'image', 'data' => ['src' => '/media/bild.jpg', 'alt' => 'Bröd', 'caption' => '', 'size' => 'wide']],
                ['id' => 'c', 'type' => 'faq', 'data' => ['items' => [['question' => 'Öppet?', 'answer' => 'Varje dag.']]]],
            ],
        ]);
        $type = ContentType::create(['handle' => 'event', 'name' => 'Evenemang', 'name_plural' => 'Evenemang', 'prefix' => 'evenemang', 'fields' => [
            ['key' => 'start', 'type' => 'date', 'label' => 'Start', 'shared' => true],
            ['key' => 'summary', 'type' => 'text', 'label' => 'Sammanfattning'],
        ]]);
        $concert = $type->entries()->create(['title' => 'Konsert', 'slug' => 'konsert', 'status' => Page::STATUS_PUBLISHED, 'fields' => ['start' => '2027-03-01', 'summary' => 'Musik']]);

        $this->actingAs($admin)->get(route('admin.translations.index'))->assertOk()->assertSee('English (2 att översätta)');
        $xml = $this->actingAs($admin)->get(route('admin.translations.export', ['locale' => 'en']))->assertOk()
            ->assertHeader('Content-Type', 'application/x-xliff+xml; charset=UTF-8')->getContent();

        $this->assertStringContainsString('<file original="page:'.$about->id.'" source-language="sv" target-language="en"', $xml);
        $this->assertStringContainsString('<trans-unit id="block.a.markdown"', $xml);
        $this->assertStringContainsString('<trans-unit id="block.b.alt"', $xml);
        $this->assertStringContainsString('<trans-unit id="block.c.items.0.answer"', $xml);
        $this->assertStringContainsString('<trans-unit id="field.summary"', $xml);
        $this->assertStringNotContainsString('field.start', $xml, 'Shared fields stay.');
        $this->assertStringNotContainsString('/media/bild.jpg', $xml, 'Images and links stay.');

        $translated = self::translateXliff($xml, ['Om oss' => 'About us', 'Vi bakar **bröd**.' => 'We bake **bread**.', 'Konsert' => 'Concert']);
        $file = UploadedFile::fake()->createWithContent('done.xlf', $translated);
        $this->actingAs($admin)->post(route('admin.translations.import'), ['file' => $file])
            ->assertRedirect(route('admin.translations.index'))
            ->assertSessionHas('status', '2 översättningar skapades och 0 uppdaterades.');

        $english = $about->translation('en');
        $this->assertSame('About us', $english->title);
        $this->assertSame('about-us', $english->slug);
        $this->assertSame(Page::STATUS_DRAFT, $english->status);
        $this->assertSame('EN: Vi är ett kafé.', $english->meta_description);
        $this->assertSame('We bake **bread**.', $english->blocks[0]['data']['markdown']);
        $this->assertSame('/media/bild.jpg', $english->blocks[1]['data']['src']);
        $this->assertSame('EN: Varje dag.', $english->blocks[2]['data']['items'][0]['answer']);
        $this->assertFalse($english->isOutdated());

        $concertEn = $concert->translation('en');
        $this->assertSame(['start' => '2027-03-01', 'summary' => 'EN: Musik'], $concertEn->fields);

        // The source changes; the next file brings the existing translation as a suggestion and updates it.
        $about->update(['blocks' => array_merge($about->blocks, [['id' => 'd', 'type' => 'heading', 'data' => ['text' => 'Hitta hit', 'level' => 2]]])]);
        $this->assertTrue($english->fresh()->isOutdated());
        $xml = $this->actingAs($admin)->get(route('admin.translations.export', ['locale' => 'en']))->getContent();
        $this->assertStringContainsString('<target>We bake **bread**.</target>', $xml);
        $this->assertStringNotContainsString('Konsert', $xml, 'Only what needs translating.');

        $file = UploadedFile::fake()->createWithContent('done.xlf', self::translateXliff($xml, ['Hitta hit' => 'Find us', 'Vi bakar **bröd**.' => 'We bake **bread**.']));
        $this->actingAs($admin)->post(route('admin.translations.import'), ['file' => $file])->assertSessionHas('status', '0 översättningar skapades och 1 uppdaterades.');
        $english = $english->fresh();
        $this->assertSame('Find us', $english->blocks[3]['data']['text']);
        $this->assertFalse($english->isOutdated());
    }

    public function test_xliff_imports_are_checked(): void
    {
        $admin = User::factory()->create();
        $translator = User::factory()->create(['role' => 'editor', 'languages' => ['sv']]);
        $about = $this->page('Om oss', 'om-oss');
        $xml = Xliff::export([$about], 'en');

        $entity = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><xliff version="1.2"><file original="page:1">&e;</file></xliff>';
        $this->actingAs($admin)->post(route('admin.translations.import'), ['file' => UploadedFile::fake()->createWithContent('x.xlf', $entity)])
            ->assertSessionHasErrors('file');
        $this->actingAs($admin)->post(route('admin.translations.import'), ['file' => UploadedFile::fake()->createWithContent('x.xlf', 'not xml')])
            ->assertSessionHasErrors('file');

        // A translator for Swedish cannot write English.
        $this->actingAs($translator)->post(route('admin.translations.import'), ['file' => UploadedFile::fake()->createWithContent('x.xlf', self::translateXliff($xml, []))])
            ->assertSessionHas('xliff_errors', fn ($errors) => str_contains($errors[0], 'Du får inte skriva på English'));
        $this->assertNull($about->translation('en'));
        $this->actingAs($translator)->get(route('admin.translations.export', ['locale' => 'en']))->assertForbidden();
    }

    public function test_a_banner_suggests_the_visitors_language(): void
    {
        $about = $this->page('Om oss', 'om-oss');
        $this->translate($about, 'en', 'About us', 'about-us');
        $this->page('Bara svenska', 'bara-svenska');

        $html = $this->get('/om-oss')->assertOk()->assertSee('id="zeems-language-suggestion"', false)->getContent();
        $this->assertStringContainsString('"text":"This page is available in English."', $html);
        $this->assertStringContainsString('"url":"https:\/\/zee.se\/en\/about-us"', str_replace('localhost:8000', 'zee.se', str_replace('http:', 'https:', $html)));
        $this->assertStringNotContainsString('"code":"sv"', $html, 'Not the language already shown.');

        // Without a translation it offers the language's home page.
        $this->get('/bara-svenska')->assertOk()->assertSee('"text":"This site is available in English."', false);
        $this->get('/en/about-us')->assertOk()->assertSee('"text":'.json_encode('Den här sidan finns på svenska.'), false);

        // Staff, and sites that turn it off, do not get it.
        $this->actingAs(User::factory()->create())->get('/om-oss')->assertOk()->assertDontSee('zeems-language-suggestion', false);
        auth()->logout();
        Setting::put(['site.language_suggestion' => false]);
        $this->get('/om-oss')->assertOk()->assertDontSee('zeems-language-suggestion', false);
    }

    public function test_right_to_left_languages(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post('/admin/languages', ['code' => 'ar'])->assertRedirect('/admin/languages');
        $this->assertSame('rtl', Languages::find('ar')->direction());
        $this->assertSame('ltr', Languages::find('en')->direction());

        $about = $this->page('Om oss', 'om-oss');
        $arabic = $this->translate($about, 'ar', 'من نحن', 'about');

        $this->actingAs($admin)->get('/ar/about')->assertOk()->assertSee('<html lang="ar" dir="rtl">', false);
        $this->get('/om-oss')->assertOk()->assertSee('<html lang="sv">', false);
        $this->actingAs($admin)->get(route('admin.pages.edit', $arabic))->assertOk()->assertSee('<div class="editor-main" lang="ar" dir="rtl">', false);
    }
}
