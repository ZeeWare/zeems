<?php

namespace App\Console\Commands;

use App\Content\Importer;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class ContentImportCommand extends Command
{
    protected $signature = 'zeems:content:import
        {file : A file from zeems:content:export or the admin}
        {--update-types : Update content types that already exist}
        {--update-entries : Update entries that already exist}
        {--user= : The email of the administrator the import runs as (default: the first administrator)}';

    protected $description = 'Import content types and entries from JSON';

    public function handle(): int
    {
        $user = $this->option('user')
            ? User::query()->where('email', $this->option('user'))->first()
            : User::query()->where('role', User::ROLE_ADMIN)->orderBy('id')->first();

        if (! $user) {
            $this->components->error('No such administrator.');

            return self::FAILURE;
        }

        $data = json_decode((string) @file_get_contents($this->argument('file')), true);

        try {
            $report = (new Importer($user, (bool) $this->option('update-types'), (bool) $this->option('update-entries')))->import(is_array($data) ? $data : []);
        } catch (ValidationException $e) {
            $this->components->error(implode(' ', array_merge(...array_values($e->errors()))));

            return self::FAILURE;
        }

        $this->components->info(__('admin.content.import.done', array_diff_key($report, ['errors' => true])));

        foreach ($report['errors'] as $error) {
            $this->components->warn($error);
        }

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
