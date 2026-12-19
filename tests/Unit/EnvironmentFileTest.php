<?php

namespace Tests\Unit;

use App\Installer\EnvironmentFile;
use Dotenv\Dotenv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EnvironmentFileTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = tempnam(sys_get_temp_dir(), 'zeems-env');
        file_put_contents($this->path, "# Comment\nAPP_NAME=Laravel\n# DB_HOST=127.0.0.1\nOTHER=keep\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public static function values(): array
    {
        return [
            'plain' => ['zeems'],
            'spaces' => ['My Site'],
            'hash' => ['pa#ss'],
            'dollar' => ['p$ss${HOME}'],
            'quotes' => ['it\'s "quoted"'],
            'backslash' => ['back\\slash'],
            'mixed' => ['p@ss"w$rd#x\'y\\z'],
            'unicode' => ['Åsa Öberg'],
            'empty' => [''],
        ];
    }

    #[DataProvider('values')]
    public function test_values_survive_a_round_trip_through_phpdotenv(string $value): void
    {
        (new EnvironmentFile($this->path))->set(['DB_PASSWORD' => $value]);

        $parsed = Dotenv::parse(file_get_contents($this->path));

        $this->assertSame($value, $parsed['DB_PASSWORD']);
    }

    public function test_it_replaces_uncomments_and_appends_while_keeping_other_lines(): void
    {
        (new EnvironmentFile($this->path))->set([
            'APP_NAME' => 'ZeeMS',
            'DB_HOST' => 'db',
            'NEW_KEY' => 'value',
        ]);

        $this->assertSame(
            "# Comment\nAPP_NAME=ZeeMS\nDB_HOST=db\nOTHER=keep\nNEW_KEY=value\n",
            file_get_contents($this->path),
        );
    }

    public function test_ensure_creates_the_file_with_an_app_key(): void
    {
        $dir = sys_get_temp_dir().'/zeems-ensure-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("$dir/.env.example", "APP_NAME=ZeeMS\nAPP_KEY=\n");

        EnvironmentFile::ensure("$dir/.env", "$dir/.env.example");
        $key = (new EnvironmentFile("$dir/.env"))->get('APP_KEY');

        $this->assertStringStartsWith('base64:', $key);
        $this->assertSame(32, strlen(base64_decode(substr($key, 7))));

        // A second run keeps the key.
        EnvironmentFile::ensure("$dir/.env", "$dir/.env.example");
        $this->assertSame($key, (new EnvironmentFile("$dir/.env"))->get('APP_KEY'));

        unlink("$dir/.env");
        unlink("$dir/.env.example");
        rmdir($dir);
    }
}
