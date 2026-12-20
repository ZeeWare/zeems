<?php

namespace Tests\Feature;

use App\Blocks\BlockRenderer;
use App\Content\Presets;
use App\Models\AccessToken;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Models\User;
use App\Static\BuildResult;
use App\Static\Changes;
use App\Static\StaticSite;
use App\Static\StaticSiteBuilder;
use App\Theme\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Incremental builds must give exactly the files a full build gives. Each
 * step changes something, builds only what changed, and compares the result
 * with a full build of the same content in another folder.
 */
class IncrementalBuildTest extends TestCase
{
    use RefreshDatabase;

    private string $out;

    private ContentType $news;

    private ContentType $places;

    private ContentType $events;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        $this->out = config('zeems.static.path');

        Setting::put([
            'site.name' => 'Quick Zee',
            'site.locale' => 'en',
            'site.mode' => 'static',
            'site.url' => 'https://www.example.com',
            'static.auto_build' => false,
        ]);

        $themes = $this->tempDir.'/themes';
        File::copyDirectory(base_path('themes'), $themes);
        config(['zeems.themes.path' => $themes]);
        $this->app->forgetInstance(ThemeManager::class);
    }

    private function site(): void
    {
        $media = config('zeems.media.path').'/2026/12';
        File::ensureDirectoryExists($media);
        file_put_contents($media.'/photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        Media::create(['path' => '2026/12/photo.png', 'original_name' => 'photo.png', 'mime_type' => 'image/png', 'size' => 70, 'width' => 1, 'height' => 1, 'alt' => 'A cup']);

        Page::factory()->create(['title' => 'Home', 'slug' => 'home', 'is_home' => true]);
        Page::factory()->create(['title' => 'About', 'slug' => 'about', 'blocks' => BlockRenderer::fromMarkdown("We roast coffee.\n\n![](/media/2026/12/photo.png)")]);
        Page::factory()->create(['title' => 'Latest', 'slug' => 'latest', 'blocks' => [
            ['id' => 'a', 'type' => 'entries', 'data' => ['content_type' => 'post', 'count' => 3, 'heading' => 'News', 'more' => true]],
        ]]);
        Page::factory()->create(['title' => 'Contact', 'slug' => 'contact']);

        $this->news = ContentType::create(Presets::all()['post']);
        $this->places = ContentType::create(['handle' => 'place', 'name' => 'Place', 'name_plural' => 'Places', 'prefix' => 'places',
            'fields' => [['key' => 'address', 'type' => 'text', 'label' => 'Address']], 'settings' => []]);
        $this->events = ContentType::create(['handle' => 'event', 'name' => 'Event', 'name_plural' => 'Events', 'prefix' => 'events',
            'fields' => [['key' => 'place', 'type' => 'entry', 'label' => 'Place', 'target' => 'place']], 'settings' => []]);

        foreach (['First news', 'Second news', 'Third news', 'Fourth news'] as $i => $title) {
            $this->news->entries()->create(['title' => $title, 'slug' => str($title)->slug(), 'status' => 'published', 'published_at' => now()->subDays(10 - $i),
                'fields' => ['summary' => "About $title", 'category' => $i % 2 ? 'press' : 'news', 'tags' => ['coffee']], 'blocks' => []]);
        }
        $park = $this->places->entries()->create(['title' => 'The Park', 'slug' => 'the-park', 'status' => 'published', 'fields' => ['address' => 'Park road 1']]);
        $this->events->entries()->create(['title' => 'Concert', 'slug' => 'concert', 'status' => 'published', 'fields' => ['place' => $park->id]]);
    }

    private function build(bool $full = false): BuildResult
    {
        StaticSite::resetQueue();

        return app(StaticSiteBuilder::class)->build(full: $full);
    }

    /** @return array<string, string> Every file of a built site but the marker, by path. */
    private function files(string $folder): array
    {
        $files = [];
        foreach (File::allFiles($folder, hidden: true) as $file) {
            if ($file->getRelativePathname() !== StaticSiteBuilder::MARKER) {
                // The address of the 404 page is made up anew each time.
                $files[$file->getRelativePathname()] = preg_replace('~zeems-404-[0-9a-f]+~', 'zeems-404', $file->getContents());
            }
        }
        ksort($files);

        return $files;
    }

    /** Build what changed, then check it against a full build of the same content. */
    private function assertIncremental(?int $pages = null): BuildResult
    {
        $result = $this->build();
        $this->assertTrue($result->incremental, 'The build rendered everything: '.$result->fullReason);
        if ($pages !== null) {
            $this->assertSame($pages, $result->pages);
        }

        $incremental = $this->files($this->out);

        // The same content, built from scratch elsewhere.
        $other = $this->tempDir.'/full';
        config(['zeems.static.path' => $other]);
        $this->build(full: true);
        config(['zeems.static.path' => $this->out]);
        $full = $this->files($other);
        File::deleteDirectory($other);

        $this->assertSame(array_keys($full), array_keys($incremental), 'The incremental build has other files than a full build.');
        foreach ($full as $path => $contents) {
            $this->assertSame($contents, $incremental[$path], "$path differs from a full build.");
        }

        return $result;
    }

    public function test_the_first_build_renders_everything_and_the_next_only_what_changed(): void
    {
        $this->site();

        $first = $this->build();
        $this->assertFalse($first->incremental);
        $this->assertSame('first_build', $first->fullReason);
        $this->assertFalse(Changes::exist());

        // Nothing changed: only the special files.
        $this->assertFalse(StaticSite::needsBuild());
        $this->assertIncremental(pages: 0);

        // A page's text: that page.
        $about = Page::query()->where('slug', 'about')->sole();
        $about->update(['blocks' => BlockRenderer::fromMarkdown("We roast coffee, slowly.\n\n![](/media/2026/12/photo.png)")]);
        $this->assertTrue(StaticSite::needsBuild());
        $this->assertIncremental(pages: 1);
        $this->assertStringContainsString('slowly', file_get_contents($this->out.'/about/index.html'));
    }

    public function test_drafts_do_not_need_a_build(): void
    {
        $this->site();
        $this->build();

        $draft = Page::factory()->draft()->create(['slug' => 'secret']);
        $draft->update(['title' => 'Still secret']);

        $this->assertFalse(Changes::exist());
        $this->assertFalse(StaticSite::needsBuild());
    }

    public function test_entries_their_lists_and_what_links_to_them(): void
    {
        $this->site();
        $this->build();

        // A new title: the entry, the archive, category and tag pages, the feed and the page that lists news.
        Entry::query()->where('slug', 'fourth-news')->sole()->update(['title' => 'Fourth news, again']);
        $result = $this->assertIncremental();
        $this->assertLessThan(Page::query()->count() + Entry::query()->count(), $result->pages);
        $this->assertStringContainsString('Fourth news, again', file_get_contents($this->out.'/latest/index.html'));

        $first = Entry::query()->where('slug', 'first-news')->sole();

        // A new address: the old file goes away.
        $first->update(['slug' => 'first-news-moved']);
        $result = $this->assertIncremental();
        $this->assertGreaterThan(0, $result->removed);
        // ZeeMS made a redirect from the old address, so a forwarding page lives there now.
        $this->assertStringContainsString('url=https://www.example.com/news/first-news-moved', file_get_contents($this->out.'/news/first-news/index.html'));

        // Unpublished: gone, and gone from the lists.
        Entry::query()->where('slug', 'second-news')->sole()->update(['status' => 'draft']);
        $this->assertIncremental();
        $this->assertDirectoryDoesNotExist($this->out.'/news/second-news');

        // Deleted.
        Entry::query()->where('slug', 'third-news')->sole()->delete();
        $this->assertIncremental();

        // A place: the event that shows it is rendered again too.
        Entry::query()->where('slug', 'the-park')->sole()->update(['title' => 'The Big Park']);
        $this->assertIncremental();
        $this->assertStringContainsString('The Big Park', file_get_contents($this->out.'/events/concert/index.html'));

        // A new entry.
        $this->news->entries()->create(['title' => 'Fifth news', 'slug' => 'fifth-news', 'status' => 'published', 'published_at' => now()->subMinute(),
            'fields' => ['category' => 'news'], 'blocks' => []]);
        $this->assertIncremental();
        $this->assertFileExists($this->out.'/news/fifth-news/index.html');
    }

    public function test_scheduled_entries_appear_when_they_go_live(): void
    {
        $this->site();
        $this->news->entries()->create(['title' => 'Later', 'slug' => 'later', 'status' => 'published', 'published_at' => now()->addHour(),
            'fields' => [], 'blocks' => []]);
        $this->build();
        $this->assertFileDoesNotExist($this->out.'/news/later/index.html');

        $this->travel(2)->hours();
        $this->assertTrue(StaticSite::needsBuild());
        $this->assertIncremental();
        $this->assertFileExists($this->out.'/news/later/index.html');
    }

    public function test_media_and_redirects(): void
    {
        $this->site();
        $this->build();

        // Alt text lives in the library: the page that shows the image is rendered again.
        Media::query()->sole()->update(['alt' => 'A cup of coffee']);
        $this->assertIncremental(pages: 1);
        $this->assertStringContainsString('alt="A cup of coffee"', file_get_contents($this->out.'/about/index.html'));

        // A new file in the library is copied, a removed one removed.
        file_put_contents(config('zeems.media.path').'/2026/12/new.png', 'png');
        Media::create(['path' => '2026/12/new.png', 'original_name' => 'new.png', 'mime_type' => 'image/png', 'size' => 3]);
        $this->assertIncremental(pages: 0);
        $this->assertFileExists($this->out.'/media/2026/12/new.png');
        File::delete(config('zeems.media.path').'/2026/12/new.png');
        Media::query()->where('path', '2026/12/new.png')->delete();
        $this->assertIncremental(pages: 0);
        $this->assertFileDoesNotExist($this->out.'/media/2026/12/new.png');

        $redirect = Redirect::create(['from_path' => '/old', 'to_path' => '/about', 'status_code' => 301]);
        $this->assertIncremental(pages: 0);
        $this->assertFileExists($this->out.'/old/index.html');

        $redirect->delete();
        $this->assertIncremental(pages: 0);
        $this->assertFileDoesNotExist($this->out.'/old/index.html');
        $this->assertFileDoesNotExist($this->out.'/_redirects');
    }

    public function test_changes_that_show_everywhere_render_everything(): void
    {
        $this->site();
        $this->build();

        // A page's title is in every page's menu.
        Page::query()->where('slug', 'contact')->sole()->update(['title' => 'Write to us']);
        $result = $this->build();
        $this->assertFalse($result->incremental);
        $this->assertSame('everything', $result->fullReason);
        $this->assertStringContainsString('Write to us', file_get_contents($this->out.'/about/index.html'));

        // Settings changed without going through the change log.
        Setting::put(['site.tagline' => 'Fresh every day']);
        $result = $this->build();
        $this->assertSame('settings', $result->fullReason);

        // A theme template edited on the server.
        $footer = app(ThemeManager::class)->path('zee-starter', 'templates/partials/footer.blade.php');
        file_put_contents($footer, file_get_contents($footer).'<!-- edited -->');
        $result = $this->build();
        $this->assertSame('settings', $result->fullReason);

        // Asked for.
        $this->assertSame('asked', $this->build(full: true)->fullReason);

        // And after all that, only what changes again.
        $this->assertIncremental(pages: 0);
    }

    public function test_the_admin_command_and_ai_tool_build_only_what_changed_or_everything(): void
    {
        $this->site();
        $admin = User::factory()->create();

        $this->actingAs($admin)->post('/admin/publish')->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->actingAs($admin)->get('/admin/publish')->assertSee('The whole site')->assertSee('Rebuild everything');

        Page::query()->where('slug', 'about')->sole()->update(['blocks' => BlockRenderer::fromMarkdown('New text.')]);
        $this->actingAs($admin)->post('/admin/publish')
            ->assertSessionHas('status', fn ($status) => str_contains($status, 'Rendered the 1 pages'));
        $this->actingAs($admin)->get('/admin/publish')->assertSee('Only what changed');

        $this->actingAs($admin)->post('/admin/publish', ['full' => '1'])
            ->assertSessionHas('status', fn ($status) => str_starts_with($status, 'Published'));

        $this->artisan('zeems:build')->expectsOutputToContain('Rendered 0 changed pages')->assertSuccessful();
        $this->artisan('zeems:build --full')->expectsOutputToContain('Built ')->assertSuccessful();

        $token = AccessToken::issue($admin, 'Test')['plain'];
        $call = fn (array $arguments) => json_decode($this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'build_site', 'arguments' => (object) $arguments]])
            ->assertOk()->json('result.content.0.text'), true);

        $this->assertTrue($call([])['only_changes']);
        $this->assertFalse($call(['full' => true])['only_changes']);
    }

    public function test_translations_in_every_language(): void
    {
        Setting::put(['site.languages' => [
            ['code' => 'en', 'name' => 'English', 'region' => 'en-GB', 'prefix' => '', 'published' => true],
            ['code' => 'sv', 'name' => 'Svenska', 'region' => 'sv-SE', 'prefix' => 'sv', 'published' => true],
        ]]);
        $this->site();
        $about = Page::query()->where('slug', 'about')->sole();
        $om = $about->newTranslation('sv');
        $om->fill(['title' => 'Om oss', 'slug' => 'om-oss', 'status' => 'published', 'published_at' => now()->subDay()])->save();

        $this->news->update(['settings' => ['translatable' => true] + (array) $this->news->settings]);
        $fourth = Entry::query()->where('slug', 'fourth-news')->sole();
        $fjarde = $fourth->newTranslation('sv');
        $fjarde->fill(['title' => 'Fjärde nyheten', 'slug' => 'fjarde-nyheten', 'status' => 'published', 'published_at' => now()->subDay()])->save();
        $this->build();
        $this->assertFileExists($this->out.'/sv/om-oss/index.html');

        // The Swedish page alone.
        $om->update(['blocks' => BlockRenderer::fromMarkdown('Vi rostar kaffe.')]);
        $this->assertIncremental(pages: 1);

        // A Swedish entry with a new address: the English one links to it.
        $fjarde->update(['slug' => 'fjarde']);
        $this->assertIncremental();
        $this->assertStringContainsString('/sv/news/fjarde"', file_get_contents($this->out.'/news/fourth-news/index.html'));

        // An entry of a type that is the same in every language.
        Entry::query()->where('slug', 'the-park')->sole()->update(['fields' => ['address' => 'Park road 2']]);
        $this->assertIncremental();
        $this->assertStringContainsString('Park road 2', file_get_contents($this->out.'/places/the-park/index.html'));
    }
}
