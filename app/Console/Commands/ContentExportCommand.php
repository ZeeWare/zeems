<?php

namespace App\Console\Commands;

use App\Content\Exporter;
use Illuminate\Console\Command;

class ContentExportCommand extends Command
{
    protected $signature = 'zeems:content:export
        {types?* : Only these content types (by handle)}
        {--no-entries : Only the content types, without their entries}
        {--out= : The file to write (default: zeems-content-<date>.json)}';

    protected $description = 'Export content types and their entries as JSON';

    public function handle(): int
    {
        $data = Exporter::export($this->argument('types') ?: null, ! $this->option('no-entries'));
        $file = $this->option('out') ?: Exporter::filename();

        if (file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n") === false) {
            $this->components->error("Cannot write {$file}.");

            return self::FAILURE;
        }

        $this->components->info(sprintf('%d content types and %d entries → %s', count($data['content_types']), count($data['entries']), $file));

        return self::SUCCESS;
    }
}
