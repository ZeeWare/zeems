<?php

namespace App\Console\Commands;

use App\Packages\PackageException;
use App\Packages\PackageManifest;
use App\Packages\PackageType;
use App\Plugins\PluginManifest;
use App\Store\Signature;
use App\Theme\ThemeManifest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\Finder;
use ZipArchive;

/**
 * Builds a plugin or theme into a zip for the store, and signs it.
 *
 *   php artisan zeems:package plugins/hello --key=zeems-package.key
 *   php artisan zeems:package themes/calm --key=… --registry=../registry/index.json --url=https://…/packages
 */
class PackageCommand extends Command
{
    /** Never put in a package. */
    public const EXCLUDE = ['.git', '.github', '.gitignore', '.gitattributes', 'node_modules', '.DS_Store', '.idea', '.vscode', 'Thumbs.db', '.env', '.zeemsignore'];

    protected $signature = 'zeems:package
        {path : The plugin or theme folder}
        {--key= : A file with the secret key from zeems:package:keygen (default: the ZEEMS_PACKAGE_KEY environment variable)}
        {--out=dist : The folder to write the zip to}
        {--registry= : A registry index.json to add the release to}
        {--url= : The web address the zip will be downloaded from, without the file name}
        {--changelog= : What changed in this version}';

    protected $description = 'Build and sign a plugin or theme zip for the store';

    public function handle(): int
    {
        $path = rtrim((string) $this->argument('path'), '/');

        try {
            [$type, $manifest] = $this->read($path);
            $zip = $this->build($path, $type, $manifest);
        } catch (PackageException|\RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $sha256 = hash_file('sha256', $zip);
        $secret = $this->secretKey();
        $signature = null;

        if ($secret !== null) {
            try {
                $signature = Signature::sign(Signature::message($type, $manifest->slug(), $manifest->version(), $sha256), $secret);
            } catch (\InvalidArgumentException $e) {
                $this->components->error($e->getMessage());

                return self::FAILURE;
            }
        } else {
            $this->components->warn('No key: the zip is not signed, and ZeeMS will not install it from a registry. Create a key with zeems:package:keygen.');
        }

        $release = array_filter([
            'version' => $manifest->version(),
            'released' => now()->toDateString(),
            'requires' => $manifest instanceof PluginManifest || $manifest instanceof ThemeManifest ? ($manifest->requires() ?: null) : null,
            'download' => null,
            'size' => filesize($zip),
            'sha256' => $sha256,
            'signature' => $signature,
            'changelog' => $this->option('changelog') ?: null,
        ], fn ($value) => $value !== null);

        $this->components->info(sprintf('%s %s %s → %s', ucfirst($type->value), $manifest->slug(), $manifest->version(), $zip));
        $this->components->twoColumnDetail('SHA-256', $sha256);
        $this->components->twoColumnDetail('Signature', $signature ?? '–');

        if ($registry = $this->option('registry')) {
            if ($signature === null) {
                $this->components->error('Only signed releases can be added to a registry.');

                return self::FAILURE;
            }

            try {
                $release['download'] = $this->downloadAddress($zip, $registry);
                $this->addToRegistry($registry, $type, $manifest, $release);
            } catch (\RuntimeException $e) {
                $this->components->error($e->getMessage());

                return self::FAILURE;
            }

            $this->components->info("Added to {$registry}.");
        } else {
            $release['download'] = $this->option('url') ? rtrim($this->option('url'), '/').'/'.basename($zip) : basename($zip);
            $this->newLine();
            $this->line(json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        return self::SUCCESS;
    }

    /** @return array{PackageType, PackageManifest} */
    private function read(string $path): array
    {
        foreach (PackageType::cases() as $type) {
            $file = $path.'/'.$type->manifestFile();

            if (! is_file($file)) {
                continue;
            }

            $data = json_decode((string) file_get_contents($file), true);
            if (! is_array($data)) {
                throw new PackageException("{$file} cannot be read: ".json_last_error_msg());
            }

            $slug = is_string($data['slug'] ?? null) ? $data['slug'] : basename((string) realpath($path));

            return [$type, $type === PackageType::Plugin
                ? PluginManifest::fromArray($slug, $path, $data)
                : ThemeManifest::fromArray($slug, $path, $data)];
        }

        throw new PackageException("{$path} has no plugin.json or theme.json.");
    }

    private function build(string $path, PackageType $type, PackageManifest $manifest): string
    {
        $out = rtrim((string) $this->option('out'), '/');
        File::ensureDirectoryExists($out);
        $target = $out.'/'.$manifest->slug().'-'.$manifest->version().'.zip';
        $outReal = realpath($out);

        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Cannot write {$target}.");
        }

        $finder = Finder::create()->files()->in($path)->ignoreDotFiles(false)->ignoreVCS(true)->sortByName()
            ->exclude(array_merge(self::EXCLUDE, $this->ignored($path)))
            ->notName(array_merge(self::EXCLUDE, ['*.zip']));

        $count = 0;
        foreach ($finder as $file) {
            if ($file->isLink()) {
                throw new \RuntimeException("Symlinks cannot be packaged: {$file->getRelativePathname()}");
            }

            // Not the output folder, if it is inside the package.
            if ($outReal && str_starts_with((string) $file->getRealPath(), $outReal.DIRECTORY_SEPARATOR)) {
                continue;
            }

            $name = $manifest->slug().'/'.str_replace('\\', '/', $file->getRelativePathname());
            $zip->addFile($file->getRealPath(), $name);
            $zip->setMtimeName($name, 315532800); // The same zip for the same files.
            $count++;
        }

        $zip->close();
        $this->components->twoColumnDetail('Files', (string) $count);

        return $target;
    }

    /** Folders listed in the package's .zeemsignore, one per line. */
    private function ignored(string $path): array
    {
        $file = $path.'/.zeemsignore';

        return is_file($file)
            ? array_values(array_filter(array_map(fn ($line) => trim($line, " \t/"), file($file)), fn ($line) => $line !== '' && ! str_starts_with($line, '#')))
            : [];
    }

    private function secretKey(): ?string
    {
        if ($file = $this->option('key')) {
            if (! is_readable($file)) {
                throw new \RuntimeException("Cannot read the key file {$file}.");
            }

            return trim((string) file_get_contents($file));
        }

        $env = getenv('ZEEMS_PACKAGE_KEY');

        return is_string($env) && $env !== '' ? $env : null;
    }

    private function downloadAddress(string $zip, string $registry): string
    {
        if ($url = $this->option('url')) {
            return rtrim($url, '/').'/'.basename($zip);
        }

        $dir = realpath(dirname($registry));
        $file = realpath($zip);

        if ($dir && $file && str_starts_with($file, $dir.DIRECTORY_SEPARATOR)) {
            return str_replace('\\', '/', substr($file, strlen($dir) + 1));
        }

        throw new \RuntimeException('Give --url, or write the zip into the registry\'s folder with --out.');
    }

    /** @param  array<string, mixed>  $release */
    private function addToRegistry(string $registry, PackageType $type, PackageManifest $manifest, array $release): void
    {
        $index = is_file($registry) ? json_decode((string) file_get_contents($registry), true) : ['schema' => 1, 'categories' => [], 'packages' => []];

        if (! is_array($index) || ! is_array($index['packages'] ?? null)) {
            throw new \RuntimeException("{$registry} is not a registry index.");
        }

        $data = json_decode((string) file_get_contents($manifest->path($type->manifestFile())), true);
        $found = false;

        foreach ($index['packages'] as &$package) {
            if (($package['type'] ?? null) === $type->value && ($package['slug'] ?? null) === $manifest->slug()) {
                $found = true;
                break;
            }
        }

        if (! $found) {
            $index['packages'][] = ['type' => $type->value, 'slug' => $manifest->slug(), 'verified' => false, 'categories' => [], 'releases' => []];
            $package = &$index['packages'][array_key_last($index['packages'])];
        }

        // Texts from the manifest; categories, pictures and "verified" are kept.
        foreach (['name', 'description', 'author', 'homepage', 'license'] as $key) {
            if (isset($data[$key])) {
                $package[$key] = $data[$key];
            }
        }

        $releases = array_values(array_filter((array) ($package['releases'] ?? []), fn ($r) => ($r['version'] ?? null) !== $release['version']));
        $releases[] = $release;
        usort($releases, fn ($a, $b) => version_compare((string) $b['version'], (string) $a['version']));
        $package['releases'] = $releases;
        unset($package);

        File::put($registry, json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }
}
