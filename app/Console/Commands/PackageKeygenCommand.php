<?php

namespace App\Console\Commands;

use App\Store\Signature;
use Illuminate\Console\Command;

class PackageKeygenCommand extends Command
{
    protected $signature = 'zeems:package:keygen {--out=zeems-package.key : The file to write the secret key to}';

    protected $description = 'Create an Ed25519 key pair for signing plugin and theme releases';

    public function handle(): int
    {
        $file = (string) $this->option('out');

        if (file_exists($file)) {
            $this->components->error("{$file} already exists. Choose another file with --out.");

            return self::FAILURE;
        }

        $keys = Signature::keyPair();

        if (file_put_contents($file, $keys['secret']."\n") === false) {
            $this->components->error("Cannot write {$file}.");

            return self::FAILURE;
        }

        @chmod($file, 0600);

        $this->components->info("The secret key is in {$file}. Keep it secret and out of version control.");
        $this->components->twoColumnDetail('Public key', $keys['public']);
        $this->line('  Sites that install from your registry set ZEEMS_STORE_PUBLIC_KEYS to the public key.');

        return self::SUCCESS;
    }
}
