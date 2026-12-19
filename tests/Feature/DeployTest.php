<?php

namespace Tests\Feature;

use App\Jobs\BuildStaticSite;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Static\Deploy\Deployer;
use App\Static\Deploy\DeployException;
use App\Static\Deploy\FilesystemTarget;
use App\Static\Deploy\LocalFiles;
use App\Static\Deploy\NetlifyTarget;
use App\Static\Deploy\S3Target;
use App\Static\StaticSiteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Tests\TestCase;

class DeployTest extends TestCase
{
    use RefreshDatabase;

    private string $out;

    private string $remote;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Http::preventStrayRequests();

        $this->out = config('zeems.static.path');
        $this->remote = sys_get_temp_dir().'/zeems-remote-'.uniqid();
        File::ensureDirectoryExists($this->remote);

        Setting::put([
            'site.name' => 'Deploy Zee',
            'site.locale' => 'en',
            'site.mode' => 'static',
            'site.url' => 'https://www.example.com',
            'static.auto_build' => false,
        ]);

        Page::factory()->create(['title' => 'Start', 'slug' => 'start', 'is_home' => true]);
        Page::factory()->create(['title' => 'About', 'slug' => 'about']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->remote);
        parent::tearDown();
    }

    private function build(): LocalFiles
    {
        app(StaticSiteBuilder::class)->build();

        return new LocalFiles($this->out);
    }

    private function localTarget(): FilesystemTarget
    {
        return new FilesystemTarget(fn () => new Filesystem(new LocalFilesystemAdapter($this->remote)), 'local test');
    }

    public function test_local_files_put_assets_first_and_the_home_page_last(): void
    {
        $files = $this->build();
        $paths = array_keys($files->files);

        $this->assertSame('index.html', end($paths));
        $this->assertNotContains('.zeems-build', $paths);
        $this->assertContains('about/index.html', $paths);
        $this->assertLessThan(array_search('about/index.html', $paths), array_search('themes/zee-starter/theme.css', $paths));
        $this->assertSame(sha1_file($this->out.'/about/index.html'), $files->files['about/index.html']['sha1']);

        $this->assertSame('text/html; charset=utf-8', LocalFiles::mimeType('about/index.html'));
        $this->assertSame('text/css; charset=utf-8', LocalFiles::mimeType('themes/zee-starter/theme.css'));
        $this->assertSame('public, max-age=31536000, immutable', LocalFiles::cacheControl('media/2026/12/a-640.webp'));
        $this->assertStringContainsString('max-age=0', LocalFiles::cacheControl('index.html'));
    }

    public function test_an_unbuilt_site_cannot_be_sent(): void
    {
        File::deleteDirectory($this->out);

        $this->expectException(DeployException::class);
        $this->expectExceptionMessage('not been built');
        new LocalFiles($this->out);
    }

    public function test_a_filesystem_target_sends_only_changes_and_only_removes_its_own_files(): void
    {
        file_put_contents($this->remote.'/keep-me.txt', 'not from ZeeMS');

        $first = $this->localTarget()->deploy($this->build());
        $this->assertGreaterThan(3, $first->uploaded);
        $this->assertSame(0, $first->deleted);
        $this->assertFileEquals($this->out.'/about/index.html', $this->remote.'/about/index.html');
        $this->assertFileExists($this->remote.'/.zeems-manifest.json');
        $this->assertFileDoesNotExist($this->remote.'/.zeems-build');

        // Nothing changed: nothing sent.
        $again = $this->localTarget()->deploy($this->build());
        $this->assertSame(0, $again->uploaded);
        $this->assertSame($first->uploaded, $again->unchanged);

        // A page removed and one edited.
        Page::query()->where('slug', 'about')->delete();
        Page::factory()->create(['title' => 'Contact', 'slug' => 'contact']);
        $third = $this->localTarget()->deploy($this->build());

        $this->assertFileDoesNotExist($this->remote.'/about/index.html');
        $this->assertFileExists($this->remote.'/contact/index.html');
        $this->assertFileExists($this->remote.'/keep-me.txt');
        $this->assertGreaterThanOrEqual(1, $third->deleted);
        $this->assertLessThan($first->uploaded, $third->uploaded);

        // --all sends every file again.
        $all = $this->localTarget()->deploy($this->build(), everything: true);
        $this->assertSame(count((new LocalFiles($this->out))->files), $all->uploaded);
    }

    public function test_a_filesystem_target_reports_connection_errors(): void
    {
        $target = new FilesystemTarget(fn () => throw new \RuntimeException('Connection refused'), 'ftp://zee@ftp.example.com/');

        try {
            $target->check();
            $this->fail('No exception');
        } catch (DeployException $e) {
            $this->assertSame('Could not connect to ftp://zee@ftp.example.com/: Connection refused', $e->getMessage());
        }
    }

    public function test_s3_requests_are_signed_like_the_aws_sdk(): void
    {
        Carbon::setTestNow('2026-12-19 10:20:30');
        Http::fake(['*' => Http::response('', 200)]);

        $target = new S3Target('my-bucket', 'eu-north-1', 'AKIDEXAMPLE', 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY', '', 'sub dir/');
        $this->assertSame('s3://my-bucket/sub dir', $target->check());

        // Signatures computed by botocore (the AWS SDK for Python) for the same requests.
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
            && $r->url() === 'https://my-bucket.s3.eu-north-1.amazonaws.com/sub%20dir/.zeems-check'
            && $r->body() === 'ZeeMS'
            && str_ends_with($r->header('Authorization')[0], 'SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature=65251cfc8a74f307bba1280ceaf8f12ab1b05679a309b754b5a59779e9b2b165'));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE'
            && str_ends_with($r->header('Authorization')[0], 'Signature=ee53a32d607762a9c7301397c0ba7609a50ce84ae7315c91f85598b99a979a7e'));
    }

    public function test_s3_compatible_endpoints_use_path_style_addresses(): void
    {
        Carbon::setTestNow('2026-12-19 10:20:30');
        Http::fake(['*' => Http::response('', 200)]);

        (new S3Target('bucket', 'auto', 'AKIDEXAMPLE', 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY', 'https://acc.r2.cloudflarestorage.com', 'sub dir/'))->check();

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
            && $r->url() === 'https://acc.r2.cloudflarestorage.com/bucket/sub%20dir/.zeems-check'
            && str_ends_with($r->header('Authorization')[0], 'Signature=07df90e71e1669eef199d7b15e95e24e059d284eef783a3693fe927f81341ad9'));
    }

    public function test_s3_deploys_send_types_and_cache_headers_and_remove_old_pages(): void
    {
        $files = $this->build();
        $manifest = ['generator' => 'ZeeMS', 'files' => [
            'index.html' => $files->files['index.html']['sha1'],
            'old-page/index.html' => 'abc',
        ]];

        Http::fake([
            '*/.zeems-manifest.json' => Http::sequence()->push(json_encode($manifest))->push('', 200),
            '*' => Http::response('', 200),
        ]);

        $result = (new S3Target('my-bucket', 'eu-north-1', 'AK', 'SK'))->deploy($files);

        $this->assertSame(1, $result->unchanged);
        $this->assertSame(1, $result->deleted);
        $this->assertSame(count($files->files) - 1, $result->uploaded);

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/about/index.html')
            && $r->header('Content-Type')[0] === 'text/html; charset=utf-8'
            && str_contains($r->header('Cache-Control')[0], 'max-age=0')
            && $r->body() === file_get_contents($this->out.'/about/index.html'));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/old-page/index.html'));
        Http::assertNotSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'https://my-bucket.s3.eu-north-1.amazonaws.com/index.html');
    }

    public function test_s3_errors_are_explained(): void
    {
        Http::fake(['*' => Http::response('<Error><Code>SignatureDoesNotMatch</Code><Message>x</Message></Error>', 403)]);

        $this->expectExceptionMessage('S3 did not accept the keys');
        (new S3Target('my-bucket', 'eu-north-1', 'AK', 'wrong'))->check();
    }

    public function test_netlify_receives_digests_and_only_the_files_it_asks_for(): void
    {
        $files = $this->build();
        $about = $files->files['about/index.html']['sha1'];

        Http::fake([
            'api.netlify.com/api/v1/sites/site-123/deploys' => Http::response(['id' => 'dep-1', 'required' => [$about]]),
            'api.netlify.com/api/v1/deploys/dep-1/files/*' => Http::response(['ok' => true]),
        ]);

        $result = (new NetlifyTarget('site-123', 'nf-token'))->deploy($files);

        $this->assertSame(1, $result->uploaded);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sites/site-123/deploys')
            && $r['files']['/about/index.html'] === $about
            && $r['files']['/index.html'] === $files->files['index.html']['sha1']
            && $r->header('Authorization')[0] === 'Bearer nf-token');
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
            && $r->url() === 'https://api.netlify.com/api/v1/deploys/dep-1/files/about/index.html'
            && $r->body() === file_get_contents($this->out.'/about/index.html'));
        Http::assertSentCount(2);
    }

    public function test_netlify_explains_a_bad_token(): void
    {
        Http::fake(['*' => Http::response(['code' => 401, 'message' => 'Access Denied'], 401)]);

        $this->expectExceptionMessage('Netlify did not accept the access token');
        (new NetlifyTarget('site-123', 'bad'))->check();
    }

    public function test_the_admin_saves_the_target_with_encrypted_secrets(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->put('/admin/publish/target', [
            'type' => 'ftp',
            'ftp' => ['host' => 'ftp.example.com', 'port' => '21', 'username' => 'zee', 'password' => 's3cret!', 'root' => '/public_html', 'ssl' => '1', 'passive' => '1'],
            'auto' => '1',
        ])->assertRedirect('/admin/publish')->assertSessionHasNoErrors();

        $stored = Setting::get('deploy.settings')['ftp'];
        $this->assertNotSame('s3cret!', $stored['password']);
        $this->assertSame('s3cret!', Crypt::decryptString($stored['password']));
        $this->assertSame('ftps://zee@ftp.example.com/public_html', app(Deployer::class)->describe());
        $this->assertTrue(app(Deployer::class)->automatic());

        // The password is never sent back to the browser.
        $this->actingAs($admin)->get('/admin/publish')->assertOk()
            ->assertSee('ftps://zee@ftp.example.com/public_html')
            ->assertSee('Saved. Leave empty to keep it.')
            ->assertDontSee('s3cret!');

        // Saving again with an empty password keeps it.
        $this->actingAs($admin)->put('/admin/publish/target', [
            'type' => 'ftp',
            'ftp' => ['host' => 'ftp.example.com', 'username' => 'zee', 'password' => '', 'root' => '/www'],
        ])->assertSessionHasNoErrors();

        $this->assertSame('s3cret!', app(Deployer::class)->config('ftp')['password']);
        $this->assertFalse(app(Deployer::class)->config('ftp')['ssl']);
        $this->assertFalse(app(Deployer::class)->automatic());
    }

    public function test_required_fields_are_validated(): void
    {
        $this->actingAs(User::factory()->create())->put('/admin/publish/target', [
            'type' => 's3',
            's3' => ['bucket' => 'Not A Bucket!', 'region' => 'eu-north-1', 'access_key' => 'AK'],
        ])->assertSessionHasErrors(['s3.bucket', 's3.secret_key']);

        $this->assertNull(Setting::get('deploy.target'));
    }

    public function test_send_now_and_the_last_result(): void
    {
        $this->build();
        Http::fake([
            'api.netlify.com/api/v1/sites/site-123/deploys' => Http::sequence()
                ->push(['id' => 'dep-1', 'required' => []])
                ->push(['message' => 'boom'], 500),
        ]);

        $admin = User::factory()->create();
        app(Deployer::class)->save('netlify', ['site_id' => 'site-123', 'token' => 'nf-token'], false);

        $this->actingAs($admin)->post('/admin/publish/deploy')
            ->assertRedirect('/admin/publish')
            ->assertSessionHas('deployed', 'Everything was already up to date on Netlify: site-123.');

        $last = app(Deployer::class)->last();
        $this->assertTrue($last['ok']);
        $this->assertSame('Netlify: site-123', $last['target']);

        $this->actingAs($admin)->post('/admin/publish/deploy')->assertSessionHasErrors('deploy');
        $this->assertFalse(app(Deployer::class)->last()['ok']);

        $this->actingAs($admin)->get('/admin/publish')->assertSee('Failed: Could not send Netlify: boom');
    }

    public function test_the_connection_test_reports_success(): void
    {
        Http::fake(['api.netlify.com/api/v1/sites/site-123' => Http::response(['name' => 'zee-site', 'ssl_url' => 'https://zee-site.netlify.app'])]);
        app(Deployer::class)->save('netlify', ['site_id' => 'site-123', 'token' => 'nf-token'], false);

        $this->actingAs(User::factory()->create())->post('/admin/publish/check')
            ->assertSessionHas('status', 'The connection works: zee-site https://zee-site.netlify.app');
    }

    public function test_automatic_builds_send_the_site(): void
    {
        Http::fake([
            'api.netlify.com/api/v1/sites/site-123/deploys' => Http::sequence()
                ->push(['id' => 'dep-1', 'required' => []])
                ->push('', 500),
        ]);
        app(Deployer::class)->save('netlify', ['site_id' => 'site-123', 'token' => 'nf-token'], true);

        (new BuildStaticSite)->handle(app(StaticSiteBuilder::class), app(Deployer::class));

        Http::assertSentCount(1);
        $this->assertTrue(app(Deployer::class)->last()['ok']);

        // A failed send does not break the build.
        (new BuildStaticSite)->handle(app(StaticSiteBuilder::class), app(Deployer::class));
        $this->assertFalse(app(Deployer::class)->last()['ok']);
    }

    public function test_the_build_command_can_deploy(): void
    {
        Http::fake([
            'api.netlify.com/api/v1/sites/site-123/deploys' => Http::response(['id' => 'dep-1', 'required' => []]),
        ]);
        app(Deployer::class)->save('netlify', ['site_id' => 'site-123', 'token' => 'nf-token'], false);

        $this->artisan('zeems:build')->assertSuccessful();
        Http::assertNothingSent();

        $this->artisan('zeems:build --deploy')->assertSuccessful()->expectsOutputToContain('Netlify: site-123');
        Http::assertSentCount(1);
    }

    public function test_deploying_without_a_target_fails_clearly(): void
    {
        $this->build();
        $this->artisan('zeems:deploy')->assertFailed()->expectsOutputToContain('Choose where to send the site first.');
    }

    public function test_sftp_fingerprints_use_the_openssh_format(): void
    {
        // ssh-keygen -lf prints SHA256:<unpadded base64> for this key.
        $key = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl';
        $this->assertSame('SHA256:'.rtrim(base64_encode(hash('sha256', base64_decode('AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl'), true)), '='), Deployer::fingerprint($key));
    }

    public function test_changing_the_sftp_host_forgets_the_fingerprint(): void
    {
        $deployer = app(Deployer::class);
        $deployer->save('sftp', ['host' => 'a.example.com', 'username' => 'zee', 'password' => 'pw', 'fingerprint' => 'SHA256:abc'], false);
        $this->assertSame('SHA256:abc', $deployer->config('sftp')['fingerprint']);

        $deployer->save('sftp', ['host' => 'b.example.com', 'username' => 'zee', 'fingerprint' => 'SHA256:abc'], false);
        $this->assertSame('', $deployer->config('sftp')['fingerprint']);
        $this->assertSame('pw', $deployer->config('sftp')['password']);
    }

    public function test_the_deploy_card_is_shown_only_in_static_mode(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->get('/admin/publish')->assertSee('Send the site')->assertSee('Amazon S3 or S3-compatible storage');

        Setting::put(['site.mode' => 'dynamic']);
        $this->actingAs($admin)->get('/admin/publish')->assertDontSee('Send the site');
        $this->actingAs($admin)->post('/admin/publish/deploy')->assertNotFound();
    }
}
