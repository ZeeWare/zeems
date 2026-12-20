<?php

namespace Tests\Feature;

use App\Blocks\BlockRenderer;
use App\Models\Media;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Theme\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class BlocksTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Zee Site']);
        $this->user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    private function page(array $blocks, array $attributes = []): Page
    {
        return Page::factory()->create($attributes + ['slug' => 'blocks', 'blocks' => $blocks]);
    }

    private function save(array $blocks, ?Page $page = null)
    {
        $data = ['title' => 'Blocks', 'slug' => 'blocks', 'status' => 'published', 'blocks' => json_encode($blocks)];

        return $this->actingAs($this->user)->from('/admin/pages/create')->{$page ? 'put' : 'post'}(
            $page ? "/admin/pages/{$page->id}" : '/admin/pages', $data,
        );
    }

    public function test_blocks_render_in_order_with_linkable_headings(): void
    {
        $this->page([
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Opening hours']],
            ['type' => 'text', 'data' => ['markdown' => 'We are **open** daily.']],
            ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'Opening hours']],
            ['type' => 'quote', 'data' => ['text' => "Best <coffee>\nin town", 'cite' => 'A guest']],
            ['type' => 'divider', 'data' => []],
            ['type' => 'button', 'data' => ['text' => 'Book a table', 'url' => '/book', 'style' => 'secondary', 'new_tab' => false]],
            ['type' => 'html', 'data' => ['html' => '<form class="newsletter"></form>']],
        ]);

        $this->get('/blocks')->assertOk()->assertSeeInOrder([
            '<h2 id="opening-hours">Opening hours</h2>',
            '<p>We are <strong>open</strong> daily.</p>',
            '<h3 id="opening-hours-2">Opening hours</h3>',
            '<p>Best &lt;coffee&gt;<br />',
            '<figcaption>A guest</figcaption>',
            '<hr>',
            '<a class="button button-secondary" href="'.url('/book').'" data-zeems-event="cta_click">Book a table</a>',
            '<form class="newsletter"></form>',
        ], false);
    }

    public function test_empty_blocks_and_blocks_of_unknown_types_are_not_shown(): void
    {
        $page = $this->page([
            ['type' => 'heading', 'data' => ['text' => '']],
            ['type' => 'image', 'data' => ['src' => '']],
            ['type' => 'button', 'data' => ['text' => 'No link', 'url' => '']],
            ['type' => 'gallery-from-a-plugin', 'data' => ['photos' => [1, 2]]],
            ['type' => 'text', 'data' => ['markdown' => 'Only me']],
        ]);

        $this->assertSame('<p>Only me</p>', trim($page->html()));
    }

    public function test_image_blocks_use_the_library_for_responsive_images_and_alt_text(): void
    {
        $this->actingAs($this->user)->post('/admin/media', ['files' => [UploadedFile::fake()->image('beach.jpg', 1600, 900)]]);
        $media = Media::firstOrFail();
        $media->update(['alt' => 'A sandy beach']);

        $page = $this->page([
            ['type' => 'image', 'data' => ['src' => $media->relativeUrl(), 'alt' => '', 'caption' => 'Our beach', 'size' => 'wide']],
            ['type' => 'image', 'data' => ['src' => $media->relativeUrl(), 'alt' => 'Own words', 'caption' => '', 'size' => 'normal']],
        ]);

        $html = $page->html();
        $this->assertStringContainsString('<figure class="zeems-image zeems-wide">', $html);
        $this->assertStringContainsString('sizes="(max-width: 1032px) 100vw, 1000px"', $html);
        $this->assertStringContainsString('alt="A sandy beach" width="1600" height="900" fetchpriority="high"', $html);
        $this->assertStringContainsString('alt="Own words" width="1600" height="900" loading="lazy"', $html);
        $this->assertStringContainsString('<figcaption>Our beach</figcaption>', $html);

        // The library knows where the file is used.
        $this->assertSame([$page->id], $media->usedBy()->pluck('id')->all());
    }

    public function test_faq_blocks_render_as_details_and_one_faq_page(): void
    {
        $this->page([
            ['type' => 'faq', 'data' => ['items' => [
                ['question' => 'Do you deliver?', 'answer' => 'Yes, in **Stockholm**.'],
                ['question' => 'Unanswered?', 'answer' => ''],
            ]]],
            ['type' => 'faq', 'data' => ['items' => [['question' => 'Gift cards?', 'answer' => 'Of course.']]]],
        ]);

        $response = $this->get('/blocks')->assertOk()
            ->assertSee('<summary>Do you deliver?</summary>', false)
            ->assertDontSee('Unanswered?');

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#', $response->getContent(), $m);
        $faq = collect($m[1])->map(fn ($json) => json_decode($json, true))->where('@type', 'FAQPage')->values();

        $this->assertCount(1, $faq);
        $this->assertSame(['Do you deliver?', 'Gift cards?'], array_column($faq[0]['mainEntity'], 'name'));
        $this->assertSame('<p>Yes, in <strong>Stockholm</strong>.</p>', $faq[0]['mainEntity'][0]['acceptedAnswer']['text']);
    }

    public function test_videos_load_nothing_from_the_provider_until_played(): void
    {
        $page = $this->page([
            ['type' => 'embed', 'data' => ['url' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'Our story']],
            ['type' => 'embed', 'data' => ['url' => 'https://vimeo.com/76979871', 'title' => '']],
        ]);

        $html = $page->html();

        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringContainsString('data-zeems-embed="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1"', $html);
        $this->assertStringContainsString('data-zeems-embed="https://player.vimeo.com/video/76979871?dnt=1&amp;autoplay=1"', $html);
        $this->assertStringContainsString('href="https://www.youtube.com/watch?v=dQw4w9WgXcQ"', $html);
        $this->assertSame(1, substr_count($html, '<script>'));
    }

    public function test_the_excerpt_and_search_preview_come_from_the_blocks(): void
    {
        $page = $this->page([
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Fresh bread']],
            ['type' => 'text', 'data' => ['markdown' => 'Baked **every** morning.']],
            ['type' => 'html', 'data' => ['html' => '<script>tracking()</script>']],
        ]);

        $this->assertSame('Fresh bread Baked every morning.', $page->excerpt());
        $this->get('/blocks')->assertSee('<meta name="description" content="Fresh bread Baked every morning.">', false);
    }

    public function test_the_admin_saves_blocks_and_cleans_them(): void
    {
        $this->save([
            ['id' => 'a1', 'type' => 'heading', 'data' => ['level' => '9', 'text' => "  Two\n lines  ", 'extra' => 'dropped']],
            ['id' => '<bad id>', 'type' => 'button', 'data' => ['text' => 'Go', 'url' => 'https://example.com', 'new_tab' => '1']],
            ['id' => 'p1', 'type' => 'from-a-plugin', 'data' => ['keep' => 'me']],
            'not a block',
        ])->assertSessionHasNoErrors();

        $blocks = Page::firstOrFail()->blocks;

        $this->assertCount(3, $blocks);
        $this->assertSame(['id' => 'a1', 'type' => 'heading', 'data' => ['level' => 2, 'text' => 'Two lines']], $blocks[0]);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{8}$/', $blocks[1]['id']);
        $this->assertTrue($blocks[1]['data']['new_tab']);
        $this->assertSame(['id' => 'p1', 'type' => 'from-a-plugin', 'data' => ['keep' => 'me']], $blocks[2]);
    }

    public function test_unsafe_links_and_unknown_videos_are_refused(): void
    {
        $this->save([
            ['type' => 'text', 'data' => ['markdown' => 'Fine']],
            ['type' => 'button', 'data' => ['text' => 'Click', 'url' => 'javascript:alert(1)']],
            ['type' => 'embed', 'data' => ['url' => 'https://example.com/video']],
            ['type' => 'image', 'data' => ['src' => '//evil.example/x.jpg']],
        ])->assertSessionHasErrors('blocks');

        $errors = session('errors')->get('blocks');
        $this->assertCount(3, $errors);
        $this->assertStringStartsWith('Block 2 (Button):', $errors[0]);
        $this->assertStringStartsWith('Block 3 (Video):', $errors[1]);
        $this->assertStringStartsWith('Block 4 (Image):', $errors[2]);
        $this->assertSame(0, Page::count());

        // The editor gets the blocks back, so nothing typed is lost.
        $this->actingAs($this->user)->get('/admin/pages/create')->assertSee('javascript:alert(1)');
    }

    public function test_saving_without_blocks_keeps_the_content(): void
    {
        $page = $this->page(BlockRenderer::fromMarkdown('Keep me'));

        $this->actingAs($this->user)->put("/admin/pages/{$page->id}", ['title' => 'New title', 'slug' => 'blocks', 'status' => 'published'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Keep me', $page->fresh()->blocks[0]['data']['markdown']);
    }

    public function test_the_editor_loads_with_the_block_types(): void
    {
        $page = $this->page(BlockRenderer::fromMarkdown('Hello'));

        $this->actingAs($this->user)->get("/admin/pages/{$page->id}/edit")->assertOk()
            ->assertSee('zeems/blocks.js', false)
            ->assertSee('"type":"faq"', false)
            ->assertSee('name="blocks"', false)
            ->assertSee('formtarget="zeems-preview"', false);
    }

    public function test_preview_renders_unsaved_changes_without_storing_them(): void
    {
        $page = $this->page(BlockRenderer::fromMarkdown('Saved text'), ['status' => 'draft']);

        $this->actingAs($this->user)->put('/admin/pages/preview', [
            '_method' => 'put',
            'title' => 'Draft title',
            'blocks' => json_encode([
                ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Not saved yet']],
                ['type' => 'button', 'data' => ['text' => 'Broken', 'url' => 'javascript:x']],
            ]),
        ])
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<h1>Draft title</h1>', false)
            ->assertSee('Not saved yet')
            ->assertDontSee('javascript:x')
            ->assertDontSee('staff-bar');

        $this->assertSame('Saved text', $page->fresh()->blocks[0]['data']['markdown']);
        $this->post('/admin/logout');
        $this->post('/admin/pages/preview', ['title' => 'x'])->assertRedirect(route('admin.login'));
    }

    public function test_themes_can_replace_a_block_template(): void
    {
        $dir = $this->tempDir.'/theme-override';
        mkdir($dir.'/blocks', 0777, true);
        file_put_contents($dir.'/blocks/divider.blade.php', '<div class="fancy-divider"></div>');

        app(ThemeManager::class)->activate();
        View::prependNamespace('theme', $dir);

        $page = $this->page([['type' => 'divider', 'data' => []]]);
        $this->assertSame('<div class="fancy-divider"></div>', trim($page->html()));
    }

    public function test_the_migration_turns_markdown_into_a_text_block_and_back(): void
    {
        $blocksMigration = ['--path' => 'database/migrations/2026_12_19_000005_add_blocks_to_pages_table.php'];
        Artisan::call('migrate:rollback', $blocksMigration);
        DB::table('pages')->insert(['title' => 'Old', 'slug' => 'old', 'content' => "## Old\n\nText with /media/a/b.jpg", 'status' => 'published']);

        Artisan::call('migrate');
        $page = Page::where('slug', 'old')->firstOrFail();
        $this->assertSame('text', $page->blocks[0]['type']);
        $this->assertSame("## Old\n\nText with /media/a/b.jpg", $page->blocks[0]['data']['markdown']);
        $this->assertStringContainsString('/media/a/b.jpg', DB::table('pages')->where('slug', 'old')->value('blocks'));

        Artisan::call('migrate:rollback', $blocksMigration);
        $this->assertSame("## Old\n\nText with /media/a/b.jpg", DB::table('pages')->where('slug', 'old')->value('content'));
        Artisan::call('migrate');
    }
}
