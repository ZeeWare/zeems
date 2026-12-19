<?php

namespace App\Updates;

/**
 * What an update does around replacing the files: maintenance mode, and the
 * steps that must run with the new code (migrations, caches, the check that
 * the site answers). Those run in new PHP processes, because the request
 * doing the update has the old version's classes loaded.
 */
interface UpdateSteps
{
    /** Check that the steps can run here, before anything changes. Why not, or null. */
    public function prepare(string $root): ?string;

    /** Turn maintenance mode on. False when it was on already, and should stay on. */
    public function down(): bool;

    public function up(): void;

    /**
     * Run with the new files in place: migrations, caches and the check.
     *
     * @param  bool  $recache  Cache the configuration and routes again, as the site did before.
     * @return string|null Why the new version does not work, or null when it does.
     */
    public function finish(string $root, string $version, bool $recache): ?string;

    /** Run after the old files are back: clear what the new version cached. */
    public function afterRollback(string $root, bool $recache): void;
}
