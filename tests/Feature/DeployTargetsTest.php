<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Static\Deploy\Blake3;
use App\Static\Deploy\CloudflareTarget;
use App\Static\Deploy\Deployer;
use App\Static\Deploy\DeployException;
use App\Static\Deploy\GitTarget;
use App\Static\Deploy\LocalFiles;
use App\Static\StaticSiteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/** Cloudflare Pages and Git. */
class DeployTargetsTest extends TestCase
{
    use RefreshDatabase;

    private string $out;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Http::preventStrayRequests();
        $this->out = config('zeems.static.path');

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

    private function build(): LocalFiles
    {
        app(StaticSiteBuilder::class)->build();

        return new LocalFiles($this->out);
    }

    public function test_blake3_matches_the_reference_implementation(): void
    {
        // From the reference implementation, for input bytes i % 251.
        $vectors = [
            0 => 'af1349b9f5f9a1a6a0404dea36dcc9499bcb25c9adc112b7cc9a93cae41f3262',
            1 => '2d3adedff11b61f14c886e35afa036736dcd87a74d27b5c1510225d0f592e213',
            64 => '4eed7141ea4a5cd4b788606bd23f46e212af9cacebacdc7d1f4c6dc7f2511b98',
            65 => 'de1e5fa0be70df6d2be8fffd0e99ceaa8eb6e8c93a63f2d8d1c30ecb6b263dee',
            1024 => '42214739f095a406f3fc83deb889744ac00df831c10daa55189b5d121c855af7',
            1025 => 'd00278ae47eb27b34faecf67b4fe263f82d5412916c1ffd97c8cb7fb814b8444',
            2048 => 'e776b6028c7cd22a4d0ba182a8bf62205d2ef576467e838ed6f2529b85fba24a',
            3073 => '7124b49501012f81cc7f11ca069ec9226cecb8a2c850cfe644e327d22d3e1cd3',
            7169 => 'a003fc7a51754a9b3c7fae0367ab3d782dccf28855a03d435f8cfe74605e7817',
            8192 => 'aae792484c8efe4f19e2ca7d371d8c467ffb10748d8a5a1ae579948f718a2a63',
            31744 => '62b6960e1a44bcc1eb1a611a8d6235b6b4b78f32e7abc4fb4c6cdcce94895c47',
            102400 => 'bc3e3d41a1146b069abffad3c0d44860cf664390afce4d9661f7902e7943e085',
        ];

        foreach ($vectors as $length => $hash) {
            $input = '';
            for ($i = 0; $i < $length; $i++) {
                $input .= chr($i % 251);
            }
            $this->assertSame($hash, Blake3::hex($input), "BLAKE3 of $length bytes");
        }

        $this->assertSame('6437b3ac38465133ffb63b75273a8db548c558465d79db03fd359c6cd5bd9d85', Blake3::hex('abc'));
    }

    public function test_cloudflare_pages_gets_only_the_missing_files_and_a_manifest(): void
    {
        $files = $this->build();
        $about = CloudflareTarget::hash('about/index.html', $files->files['about/index.html']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $about);

        $api = 'api.cloudflare.com/client/v4/';
        Http::fake([
            $api.'accounts/acc-1/pages/projects/zee/upload-token' => Http::response(['success' => true, 'result' => ['jwt' => 'upload-jwt']]),
            $api.'pages/assets/check-missing' => Http::response(['success' => true, 'result' => [$about]]),
            $api.'pages/assets/upload' => Http::response(['success' => true, 'result' => null]),
            $api.'pages/assets/upsert-hashes' => Http::response(['success' => true, 'result' => true]),
            $api.'accounts/acc-1/pages/projects/zee/deployments' => Http::response(['success' => true, 'result' => ['id' => 'd1', 'url' => 'https://abc123.zee.pages.dev']]),
        ]);

        $result = (new CloudflareTarget('acc-1', 'zee', 'cf-token'))->deploy($files);

        $this->assertSame(1, $result->uploaded);
        $this->assertSame(count($files->files) - 1, $result->unchanged);
        $this->assertSame('https://abc123.zee.pages.dev', $result->url);

        // The API token for the account, the short-lived key for the files.
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/upload-token') && $r->header('Authorization')[0] === 'Bearer cf-token');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/check-missing')
            && $r->header('Authorization')[0] === 'Bearer upload-jwt' && in_array($about, $r['hashes'], true));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/pages/assets/upload')
            && count($r->data()) === 1
            && $r->data()[0]['key'] === $about
            && base64_decode($r->data()[0]['value']) === file_get_contents($this->out.'/about/index.html')
            && $r->data()[0]['metadata']['contentType'] === 'text/html; charset=utf-8');

        // The deployment: every path with its hash, and the cache rules beside the files.
        Http::assertSent(function (Request $r) use ($about) {
            if (! str_ends_with($r->url(), '/deployments')) {
                return false;
            }
            $parts = collect($r->data())->keyBy('name');
            $manifest = json_decode($parts['manifest']['contents'], true);

            return $r->header('Authorization')[0] === 'Bearer cf-token'
                && $manifest['/about/index.html'] === $about
                && isset($manifest['/index.html'], $manifest['/sitemap.xml'])
                && ! isset($parts['branch'])
                && str_contains($parts['_headers']['contents'], "/media/*\n  Cache-Control: public, max-age=31536000, immutable");
        });
    }

    public function test_cloudflare_errors_are_explained(): void
    {
        Http::fake(['*' => Http::response(['success' => false, 'errors' => [['code' => 10000, 'message' => 'Authentication error']]], 403)]);
        $this->expectExceptionMessage('Cloudflare did not accept the API token');
        (new CloudflareTarget('acc-1', 'zee', 'bad'))->check();
    }

    public function test_cloudflare_check_shows_the_address(): void
    {
        Http::fake([
            'api.cloudflare.com/client/v4/accounts/acc-1/pages/projects/zee' => Http::response(['success' => true, 'result' => ['subdomain' => 'zee.pages.dev', 'domains' => ['zee.pages.dev', 'www.zee.se']]]),
            'api.cloudflare.com/client/v4/accounts/acc-1/pages/projects/zee/upload-token' => Http::response(['success' => true, 'result' => ['jwt' => 'j']]),
        ]);

        $this->assertSame('https://zee.pages.dev (www.zee.se) · preview', (new CloudflareTarget('acc-1', 'zee', 't', 'preview'))->check());
    }

    public function test_the_admin_sets_up_cloudflare_pages(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/admin/publish')->assertSee('Cloudflare Pages')->assertSee('Account ID')->assertSee('Cloudflare Pages → Edit');

        $this->actingAs($admin)->put('/admin/publish/target', [
            'type' => 'cloudflare',
            'cloudflare' => ['account_id' => 'acc-1', 'project' => 'zee', 'token' => 'cf-token', 'branch' => ''],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Cloudflare Pages: zee', app(Deployer::class)->describe());
        $this->assertInstanceOf(CloudflareTarget::class, app(Deployer::class)->make());
    }

    private function git(string $dir, string ...$arguments): string
    {
        return Process::path($dir)->env(['GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_CONFIG_NOSYSTEM' => '1'])->run(['git', ...$arguments])->throw()->output();
    }

    public function test_git_pushes_the_site_to_a_branch_and_keeps_files_it_did_not_put_there(): void
    {
        $remote = $this->tempDir.'/remote.git';
        $seed = $this->tempDir.'/seed';
        File::ensureDirectoryExists($remote);
        File::ensureDirectoryExists($seed);
        $this->git($remote, 'init', '--quiet', '--bare');

        // The repository already has a README and a CNAME for GitHub Pages.
        $this->git($seed, 'init', '--quiet', '--initial-branch', 'pages');
        file_put_contents($seed.'/README.md', 'My site');
        file_put_contents($seed.'/CNAME', 'www.example.com');
        $this->git($seed, 'add', '.');
        $this->git($seed, '-c', 'user.name=T', '-c', 'user.email=t@t', 'commit', '--quiet', '-m', 'Start');
        $this->git($seed, 'push', '--quiet', $remote, 'pages');

        $files = $this->build();
        app(Deployer::class)->save('git', ['url' => 'file://'.$remote, 'branch' => 'pages', 'author' => 'Zee Bot <bot@example.com>'], false);
        $this->assertSame('file://'.$remote.' · pages', app(Deployer::class)->describe());

        $result = app(Deployer::class)->deploy();
        $this->assertSame(count($files->files), $result->uploaded);

        $tree = $this->git($remote, 'ls-tree', '-r', '--name-only', 'pages');
        foreach (['index.html', 'about/index.html', 'sitemap.xml', '.nojekyll', '.zeems-manifest.json', 'README.md', 'CNAME'] as $file) {
            $this->assertStringContainsString($file."\n", $tree);
        }
        $this->assertStringContainsString('Zee Bot <bot@example.com>', $this->git($remote, 'log', '-1', '--format=%an <%ae>', 'pages'));

        // Nothing changed: no new commit.
        $head = $this->git($remote, 'rev-parse', 'pages');
        $again = app(Deployer::class)->deploy();
        $this->assertSame(0, $again->uploaded);
        $this->assertSame($head, $this->git($remote, 'rev-parse', 'pages'));

        // A page removed from the site is removed from the branch; README and CNAME stay.
        Page::query()->where('slug', 'about')->sole()->delete();
        $this->build();
        $removed = app(Deployer::class)->deploy();
        $this->assertSame(1, $removed->deleted);
        $tree = $this->git($remote, 'ls-tree', '-r', '--name-only', 'pages');
        $this->assertStringNotContainsString('about/index.html', $tree);
        $this->assertStringContainsString("README.md\n", $tree);
        $this->assertStringContainsString("CNAME\n", $tree);
        $this->assertSame(3, (int) trim($this->git($remote, 'rev-list', '--count', 'pages')));
    }

    public function test_git_creates_a_new_branch_in_a_folder(): void
    {
        $remote = $this->tempDir.'/empty.git';
        File::ensureDirectoryExists($remote);
        $this->git($remote, 'init', '--quiet', '--bare');
        $this->build();

        app(Deployer::class)->save('git', ['url' => 'file://'.$remote, 'branch' => 'gh-pages', 'folder' => 'docs'], false);
        $this->assertStringContainsString('the branch is created on the first send', app(Deployer::class)->check());

        app(Deployer::class)->deploy();
        $tree = $this->git($remote, 'ls-tree', '-r', '--name-only', 'gh-pages');
        $this->assertStringContainsString("docs/index.html\n", $tree);
        $this->assertStringContainsString("docs/.nojekyll\n", $tree);
        $this->assertStringContainsString('Deploy Zee', $this->git($remote, 'log', '-1', '--format=%an', 'gh-pages'));
    }

    public function test_git_tokens_stay_off_the_command_line_and_out_of_messages(): void
    {
        app(Deployer::class)->save('git', ['url' => 'https://bot:ghp_secret123@localhost:1/zee/site.git', 'branch' => 'main'], false);

        // A token pasted into the address is not shown.
        $this->assertSame('https://localhost:1/zee/site.git · main', app(Deployer::class)->describe());

        try {
            app(Deployer::class)->check();
            $this->fail('Nothing answers on port 1.');
        } catch (DeployException $e) {
            $this->assertStringNotContainsString('ghp_secret123', $e->getMessage());
        }

        $this->expectExceptionMessage('The repository address must start with https://');
        app(Deployer::class)->save('git', ['url' => 'ftp://example.com/repo', 'branch' => 'main'], false);
        app(Deployer::class)->make();
    }

    public function test_bad_branch_names_are_refused(): void
    {
        app(Deployer::class)->save('git', ['url' => 'https://example.com/r.git', 'branch' => 'main; rm -rf /'], false);

        $this->expectException(DeployException::class);
        app(Deployer::class)->make();
    }

    public function test_safe_urls(): void
    {
        $this->assertSame('https://github.com/a/b.git', GitTarget::safeUrl('https://x-access-token:abc@github.com/a/b.git'));
        $this->assertSame('git@github.com:a/b.git', GitTarget::safeUrl('git@github.com:a/b.git'));
    }
}
