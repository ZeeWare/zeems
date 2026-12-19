<?php

namespace App\Console\Commands;

use App\Store\Signature;
use App\Updates\Updater;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\Finder;
use ZipArchive;

/**
 * Builds a release of ZeeMS itself into a zip, signs it, and adds it to a
 * feed of releases (see docs/UPDATES.md). Run it in a clean checkout after
 * `composer install --no-dev --optimize-autoloader`.
 *
 *   php artisan zeems:release --key=zeems-release.key --feed=../releases/index.json --out=../releases
 */
class ReleaseCommand extends Command
{
    /** Never in a release. */
    public const EXCLUDE = ['.git', '.github', '.gitignore', '.gitattributes', 'node_modules', '.DS_Store', '.idea', '.vscode', 'Thumbs.db', '.env', '.phpunit.cache', '.phpunit.result.cache'];

    protected $signature = 'zeems:release
        {--root= : The ZeeMS folder to release (default: this one)}
        {--key= : A file with the secret key from zeems:package:keygen (default: the ZEEMS_RELEASE_KEY environment variable)}
        {--out=dist : The folder to write the zip to}
        {--feed= : A feed index.json to add the release to}
        {--url= : The web address the zip will be downloaded from, without the file name}
        {--changelog= : What changed in this version}
        {--security : The release fixes a security problem}
        {--requires-php= : The PHP versions it needs, e.g. ">=8.3"}
        {--requires-zeems= : The versions it can be installed over, e.g. ">=1.0"}';

    protected $description = 'Build and sign a release of ZeeMS for updates';

    public function handle(): int
    {
        $root = rtrim((string) ($this->option('root') ?: base_path()), '/');
        $version = Updater::versionIn($root);

        if ($version === null) {
            $this->components->error("{$root} has no config/zeems.php with a version.");

            return self::FAILURE;
        }

        if (str_contains($version, '-dev')) {
            $this->components->warn("The version is {$version}. Set the release's version in config/zeems.php first.");
        }

        if (is_dir($root.'/vendor/phpunit')) {
            $this->components->warn('vendor/ has development packages. Run composer install --no-dev --optimize-autoloader first.');
        }

        try {
            $secret = $this->secretKey() ?? throw new \RuntimeException('A key is needed: --key or ZEEMS_RELEASE_KEY. Create one with zeems:package:keygen.');
            $zip = $this->build($root, $version);
        } catch (\RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $sha256 = hash_file('sha256', $zip);

        try {
            $signature = Signature::sign(Signature::coreMessage($version, $sha256), $secret);
        } catch (\InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $release = array_filter([
            'version' => $version,
            'released' => now()->toDateString(),
            'security' => $this->option('security') ? true : null,
            'requires' => array_filter(['php' => $this->option('requires-php'), 'zeems' => $this->option('requires-zeems')]) ?: null,
            'download' => $this->option('url') ? rtrim($this->option('url'), '/').'/'.basename($zip) : basename($zip),
            'size' => filesize($zip),
            'sha256' => $sha256,
            'signature' => $signature,
            'changelog' => $this->option('changelog') ?: null,
        ], fn ($value) => $value !== null);

        $this->components->info("ZeeMS {$version} → {$zip}");
        $this->components->twoColumnDetail('SHA-256', $sha256);
        $this->components->twoColumnDetail('Signature', $signature);

        if ($feed = $this->option('feed')) {
            try {
                if (! $this->option('url')) {
                    $release['download'] = $this->relativeTo($zip, $feed);
                }

                $this->addToFeed($feed, $release);
            } catch (\RuntimeException $e) {
                $this->components->error($e->getMessage());

                return self::FAILURE;
            }

            $this->components->info("Added to {$feed}.");
        } else {
            $this->newLine();
            $this->line(json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        return self::SUCCESS;
    }

    private function build(string $root, string $version): string
    {
        $out = rtrim((string) $this->option('out'), '/');
        File::ensureDirectoryExists($out);
        $target = $out.'/zeems-'.$version.'.zip';
        $outReal = realpath($out);
        $folder = 'zeems-'.$version.'/';

        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Cannot write {$target}.");
        }

        $count = 0;
        $add = function (string $file, string $name) use ($zip, $folder, $outReal, &$count) {
            if ($outReal && str_starts_with((string) realpath($file), $outReal.DIRECTORY_SEPARATOR)) {
                return;
            }

            $zip->addFile($file, $folder.$name);
            $zip->setMtimeName($folder.$name, 315532800);
            $count++;
        };

        foreach ([...Updater::CORE, ...Updater::MERGE] as $part) {
            $path = $root.'/'.$part;

            if (is_file($path)) {
                $add($path, $part);

                continue;
            }

            if (! is_dir($path)) {
                continue;
            }

            $finder = Finder::create()->files()->in($path)->ignoreDotFiles(false)->ignoreVCS(true)->sortByName()
                ->exclude(self::EXCLUDE)->notName([...self::EXCLUDE, ...Updater::DATABASE_FILES]);

            if ($part === 'public') {
                $finder->exclude(array_merge(Updater::PUBLIC_KEEP, ['media']));
            }

            foreach ($finder as $file) {
                $relative = $part.'/'.str_replace('\\', '/', $file->getRelativePathname());

                // Caches made on this machine.
                if (str_starts_with($relative, 'bootstrap/cache/')) {
                    continue;
                }

                $add($file->getPathname(), $relative);
            }
        }

        // The folder for caches, empty.
        $zip->addFromString($folder.'bootstrap/cache/.gitignore', "*\n!.gitignore\n");

        $zip->close();
        $this->components->twoColumnDetail('Files', (string) $count);

        return $target;
    }

    private function secretKey(): ?string
    {
        if ($file = $this->option('key')) {
            if (! is_readable($file)) {
                throw new \RuntimeException("Cannot read the key file {$file}.");
            }

            return trim((string) file_get_contents($file));
        }

        $env = getenv('ZEEMS_RELEASE_KEY');

        return is_string($env) && $env !== '' ? $env : null;
    }

    private function relativeTo(string $zip, string $feed): string
    {
        $dir = realpath(dirname($feed));
        $file = realpath($zip);

        if ($dir && $file && str_starts_with($file, $dir.DIRECTORY_SEPARATOR)) {
            return str_replace('\\', '/', substr($file, strlen($dir) + 1));
        }

        throw new \RuntimeException('Give --url, or write the zip into the feed\'s folder with --out.');
    }

    /** @param  array<string, mixed>  $release */
    private function addToFeed(string $feed, array $release): void
    {
        $index = is_file($feed) ? json_decode((string) file_get_contents($feed), true) : ['schema' => 1, 'releases' => []];

        if (! is_array($index) || ! is_array($index['releases'] ?? null)) {
            throw new \RuntimeException("{$feed} is not a feed of releases.");
        }

        $releases = array_values(array_filter($index['releases'], fn ($r) => ($r['version'] ?? null) !== $release['version']));
        $releases[] = $release;
        usort($releases, fn ($a, $b) => version_compare((string) $b['version'], (string) $a['version']));
        $index['releases'] = $releases;

        File::ensureDirectoryExists(dirname($feed));
        File::put($feed, json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }
}
