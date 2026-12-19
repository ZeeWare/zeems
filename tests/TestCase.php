<?php

namespace Tests;

use App\Installer\InstallState;
use App\Static\StaticSite;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    /** A scratch folder for this test's lock file, .env and SQLite files. */
    protected string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir().'/zeems-test-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->tempDir);
        file_put_contents($this->tempDir.'/.env', "APP_KEY=base64:dGVzdA==\nDB_CONNECTION=sqlite\n# DB_HOST=127.0.0.1\n");

        config([
            'zeems.lock_path' => $this->tempDir.'/installed.json',
            'zeems.env_path' => $this->tempDir.'/.env',
            'zeems.static.path' => $this->tempDir.'/static',
            'zeems.media.path' => $this->tempDir.'/media',
        ]);

        StaticSite::resetQueue();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    protected function markInstalled(): void
    {
        InstallState::fromConfig()->markInstalled('test');
    }
}
