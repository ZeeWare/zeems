<?php

namespace Tests\Feature;

use App\Blocks\BlockRenderer;
use App\Media\MediaManager;
use App\Models\Media;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Static\StaticSiteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MediaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        $this->user = User::factory()->create();
        $this->root = config('zeems.media.path');
    }

    private function upload(UploadedFile ...$files)
    {
        return $this->actingAs($this->user)->post('/admin/media', ['files' => $files]);
    }

    /** A JPEG with an EXIF block, like a phone photo with GPS data. */
    private function jpegWithExif(int $width = 1200, int $height = 800): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 30, 120, 200));
        ob_start();
        imagejpeg($image);
        $jpeg = ob_get_clean();

        $exif = "Exif\0\0".str_repeat('GPSLatitude=59.3293;', 10);
        $segment = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;
        $path = $this->tempDir.'/phone-photo.jpg';
        file_put_contents($path, substr($jpeg, 0, 2).$segment.substr($jpeg, 2));

        return new UploadedFile($path, 'Phone Photo.JPG', 'image/jpeg', null, true);
    }

    public function test_uploading_an_image_strips_exif_and_makes_responsive_variants(): void
    {
        $this->upload($this->jpegWithExif())->assertRedirect('/admin/media')->assertSessionHasNoErrors();

        $media = Media::firstOrFail();
        $this->assertMatchesRegularExpression('#^\d{4}/\d{2}/phone-photo-[a-z0-9]{6}\.jpg$#', $media->path);
        $this->assertSame('image/jpeg', $media->mime_type);
        $this->assertSame([1200, 800], [$media->width, $media->height]);
        $this->assertSame($this->user->id, $media->uploaded_by);

        $stored = file_get_contents($this->root.'/'.$media->path);
        $this->assertStringNotContainsString('GPSLatitude', $stored);
        $this->assertStringNotContainsString('Exif', $stored);

        $webp = collect($media->variants)->where('format', 'webp')->pluck('width')->sort()->values()->all();
        $this->assertSame([480, 960, 1200], $webp);
        foreach ($media->variants as $variant) {
            $this->assertFileExists($this->root.'/'.$variant['path']);
        }
    }

    public function test_huge_images_are_scaled_down(): void
    {
        $this->upload(UploadedFile::fake()->image('huge.png', 4000, 1000))->assertSessionHasNoErrors();

        $media = Media::firstOrFail();
        $this->assertSame([2560, 640], [$media->width, $media->height]);
        $this->assertSame([2560, 640], array_slice(getimagesize($this->root.'/'.$media->path), 0, 2));
    }

    public function test_files_are_checked_by_their_contents_not_their_name(): void
    {
        $php = UploadedFile::fake()->createWithContent('innocent.jpg', '<?php system($_GET["c"]);');
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');

        $this->upload($php)->assertSessionHasErrors('files.0');
        $this->upload($svg)->assertSessionHasErrors('files.0');
        $this->assertSame(0, Media::count());
        $this->assertSame([], glob($this->root.'/*/*/*') ?: []);
    }

    public function test_pdfs_and_gifs_are_kept_as_uploaded(): void
    {
        $pdf = UploadedFile::fake()->createWithContent('Price list.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $gif = UploadedFile::fake()->image('anim.gif', 50, 40);
        $gifBytes = file_get_contents($gif->getRealPath());

        $this->upload($pdf, $gif)->assertSessionHasNoErrors();

        $pdfMedia = Media::firstWhere('mime_type', 'application/pdf');
        $this->assertStringEndsWith('.pdf', $pdfMedia->path);
        $this->assertSame('[Price list.pdf](/media/'.$pdfMedia->path.')', $pdfMedia->markdown());

        $gifMedia = Media::firstWhere('mime_type', 'image/gif');
        $this->assertSame($gifBytes, file_get_contents($this->root.'/'.$gifMedia->path));
        $this->assertSame([50, 40], [$gifMedia->width, $gifMedia->height]);
    }

    public function test_library_images_render_as_responsive_pictures(): void
    {
        $this->upload($this->jpegWithExif(), UploadedFile::fake()->image('second.png', 800, 600));
        [$photo, $second] = Media::orderBy('id')->get()->all();
        $photo->update(['alt' => 'A blue sky']);

        $page = Page::factory()->create([
            'slug' => 'gallery',
            'blocks' => BlockRenderer::fromMarkdown("Intro\n\n![](/media/{$photo->path})\n\n![Own alt](/media/{$second->path})\n\n![](/media/not/in-library.jpg)"),
        ]);

        $html = $page->html();

        $this->assertStringContainsString('<picture><source type="image/webp" srcset="'.url('media/'.$photo->variants[0]['path']).' 480w', $html);
        $this->assertStringContainsString('alt="A blue sky" width="1200" height="800" fetchpriority="high"', $html);
        $this->assertStringContainsString('alt="Own alt" width="800" height="600" loading="lazy"', $html);
        $this->assertStringContainsString('<img src="/media/not/in-library.jpg" alt="" />', $html);

        $this->get('/gallery')->assertOk()->assertSee('<picture>', false);
    }

    public function test_alt_text_per_language(): void
    {
        Setting::put(['site.locale' => 'sv', 'site.languages' => [
            ['code' => 'sv', 'name' => 'Svenska', 'prefix' => 'sv', 'published' => true],
            ['code' => 'en', 'name' => 'English', 'prefix' => 'en', 'published' => true],
        ]]);
        $this->upload($this->jpegWithExif());
        $photo = Media::query()->firstOrFail();

        $this->actingAs($this->user)->get(route('admin.media.edit', $photo))->assertOk()->assertSee('name="alt_translations[en]"', false);
        $this->actingAs($this->user)->put(route('admin.media.update', $photo), ['alt' => 'En blå himmel', 'alt_translations' => ['en' => 'A blue sky', 'xx' => 'Nope']])
            ->assertSessionHasNoErrors();
        $this->assertSame(['en' => 'A blue sky'], $photo->fresh()->alt_translations);

        $blocks = BlockRenderer::fromMarkdown("![](/media/{$photo->path})");
        Page::factory()->create(['slug' => 'bild', 'locale' => 'sv', 'blocks' => $blocks]);
        Page::factory()->create(['slug' => 'picture', 'locale' => 'en', 'blocks' => $blocks]);

        $this->get('/bild')->assertOk()->assertSee('alt="En blå himmel"', false);
        $this->get('/en/picture')->assertOk()->assertSee('alt="A blue sky"', false);
    }

    public function test_static_builds_include_the_media_files(): void
    {
        Setting::put(['site.mode' => 'static', 'site.url' => 'https://static.test', 'static.auto_build' => false]);
        $this->upload($this->jpegWithExif());
        $media = Media::firstOrFail();
        Page::factory()->create(['slug' => 'photo', 'blocks' => BlockRenderer::fromMarkdown("![](/media/{$media->path})")]);

        app(StaticSiteBuilder::class)->build();

        $out = config('zeems.static.path');
        $this->assertFileExists($out.'/media/'.$media->path);
        $this->assertFileExists($out.'/media/'.$media->variants[0]['path']);
        $this->assertStringContainsString('src="https://static.test/media/'.$media->path.'"', file_get_contents($out.'/photo/index.html'));
    }

    public function test_editing_alt_text_and_deleting(): void
    {
        $this->upload($this->jpegWithExif());
        $media = Media::firstOrFail();
        Page::factory()->create(['title' => 'Uses it', 'blocks' => BlockRenderer::fromMarkdown("![]({$media->relativeUrl()})")]);

        $this->actingAs($this->user)->get("/admin/media/{$media->id}/edit")->assertOk()->assertSee('Uses it');

        $this->actingAs($this->user)
            ->put("/admin/media/{$media->id}", ['alt' => 'Sunset over Stockholm'])
            ->assertRedirect("/admin/media/{$media->id}/edit");
        $this->assertSame('Sunset over Stockholm', $media->fresh()->alt);

        $files = [$media->path, ...array_column($media->variants, 'path')];
        $this->actingAs($this->user)->delete("/admin/media/{$media->id}")->assertRedirect('/admin/media');

        $this->assertModelMissing($media);
        foreach ($files as $file) {
            $this->assertFileDoesNotExist($this->root.'/'.$file);
        }
    }

    public function test_the_picker_lists_and_uploads_as_json(): void
    {
        $this->actingAs($this->user)
            ->postJson('/admin/media', ['files' => [UploadedFile::fake()->image('cat.png', 600, 400)]])
            ->assertCreated()
            ->assertJsonPath('items.0.name', 'cat.png')
            ->assertJsonPath('errors', []);

        $this->actingAs($this->user)
            ->getJson('/admin/media?q=cat')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.markdown', '![](/media/'.Media::first()->path.')');

        $this->actingAs($this->user)->getJson('/admin/media?q=dog')->assertJsonCount(0);
    }

    public function test_the_library_and_dashboard_flag_missing_alt_text(): void
    {
        $this->upload(UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.png'));
        Media::first()->update(['alt' => 'Described']);

        $this->actingAs($this->user)->get('/admin/media?filter=missing-alt')
            ->assertOk()->assertSee('b.png')->assertDontSee('a.png');

        $this->actingAs($this->user)->get('/admin')
            ->assertViewHas('seo', fn ($seo) => $seo['missing_alt'] === 1);
    }

    public function test_too_large_a_request_gets_its_own_error_page(): void
    {
        $tooBig = ['CONTENT_LENGTH' => (string) (MediaManager::iniBytes((string) ini_get('post_max_size')) + 1)];

        $this->actingAs($this->user)->call('POST', '/admin/media', [], [], [], $tooBig)
            ->assertStatus(413)
            ->assertSee(__('errors.413.title'))
            ->assertSee(__('errors.413.tip'))
            ->assertDontSee('Oops! An Error Occurred');

        $this->actingAs($this->user)->call('POST', '/admin/media', [], [], [], $tooBig + ['HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(413)
            ->assertJsonPath('message', __('errors.413.title').'. '.__('errors.413.text'));
    }

    public function test_the_library_uploads_one_file_per_request(): void
    {
        // The library and the picker send each file on its own, so a big batch never adds up past post_max_size.
        $this->actingAs($this->user)->get('/admin/media')
            ->assertOk()
            ->assertSee('window.zeemsUploadMedia', false)
            ->assertSee("data.append('files[]', file)", false);
    }

    public function test_media_requires_sign_in(): void
    {
        $this->get('/admin/media')->assertRedirect(route('admin.login'));
        $this->post('/admin/media')->assertRedirect(route('admin.login'));
    }
}
