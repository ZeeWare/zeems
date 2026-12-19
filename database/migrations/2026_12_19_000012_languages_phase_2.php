<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multilingual sites, phase 2 (docs/FLERSPRAK.md):
 * - source_snapshot: the source's content when a translation was made or
 *   last brought up to date, to show what changed in it since;
 * - media.alt_translations: alt text per language;
 * - users.languages: the languages a user may work in (null: all).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['pages', 'entries'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->json('source_snapshot')->nullable()->after('source_updated_at');
            });
        }

        Schema::table('media', function (Blueprint $table) {
            $table->json('alt_translations')->nullable()->after('alt');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('languages')->nullable()->after('locale');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('languages');
        });

        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn('alt_translations');
        });

        foreach (['pages', 'entries'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('source_snapshot');
            });
        }
    }
};
