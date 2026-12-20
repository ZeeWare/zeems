<?php

namespace App\Console\Commands;

use App\Installer\InstallState;
use App\Static\Deploy\Deployer;
use App\Static\Deploy\DeployException;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class DeployCommand extends Command
{
    protected $signature = 'zeems:deploy
        {--all : Send every file, not only the ones that changed}
        {--check : Only test the connection}';

    protected $description = 'Send the built static site to the deploy target (FTP, SFTP, S3 or Netlify)';

    public function handle(Deployer $deployer): int
    {
        if (! InstallState::fromConfig()->isInstalled()) {
            $this->components->error('ZeeMS is not installed yet. Run zeems:install first.');

            return self::FAILURE;
        }

        try {
            if ($this->option('check')) {
                $this->components->info('Connected: '.$deployer->check());

                return self::SUCCESS;
            }

            $result = $deployer->deploy(
                $this->option('all'),
                fn (string $path) => $this->output->isVerbose() ? $this->line("  $path") : null,
            );
        } catch (DeployException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Sent %d %s (%s), removed %d, %d unchanged → %s in %.1fs',
            $result->uploaded, Str::plural('file', $result->uploaded), $this->bytes($result->bytes), $result->deleted, $result->unchanged, $deployer->describe(), $result->seconds,
        ));

        return self::SUCCESS;
    }

    private function bytes(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : round($bytes / 1024).' kB';
    }
}
