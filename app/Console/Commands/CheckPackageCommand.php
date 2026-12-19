<?php

namespace App\Console\Commands;

use App\Packages\PackageType;
use App\Plugins\PluginManager;
use App\Theme\ThemeManager;
use App\Theme\ThemeManifest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Loads one plugin or theme and reports whether it works. Run in its own
 * process after an update from the store (see App\Store\HealthCheck).
 */
class CheckPackageCommand extends Command
{
    protected $signature = 'zeems:check-package {type : plugin or theme} {slug}';

    protected $description = 'Check that a plugin or theme loads';

    protected $hidden = true;

    public function handle(PluginManager $plugins, ThemeManager $themes): int
    {
        $type = PackageType::tryFrom((string) $this->argument('type'));
        $slug = (string) $this->argument('slug');

        try {
            match ($type) {
                PackageType::Plugin => $plugins->check($slug),
                PackageType::Theme => $this->checkTheme($themes, $slug),
                default => throw new \InvalidArgumentException('The type must be plugin or theme.'),
            };
        } catch (Throwable $e) {
            $this->line($e->getMessage());

            return self::FAILURE;
        }

        $this->line('OK');

        return self::SUCCESS;
    }

    /** The theme's manifest is valid and every template compiles to valid PHP. */
    private function checkTheme(ThemeManager $themes, string $slug): void
    {
        $manifest = ThemeManifest::fromDirectory($themes->path($slug));

        if ($reason = $manifest->incompatibility()) {
            throw new \RuntimeException($reason);
        }

        foreach (File::allFiles($manifest->path('templates')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            try {
                token_get_all(Blade::compileString($file->getContents()), TOKEN_PARSE);
            } catch (\ParseError $e) {
                throw new \RuntimeException($file->getRelativePathname().': '.$e->getMessage().' (line '.$e->getLine().' of the compiled template)');
            }
        }
    }
}
