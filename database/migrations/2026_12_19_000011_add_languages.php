<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Multilingual sites (docs/FLERSPRAK.md): every page and entry gets a
 * language and a translation group, which its translations share.
 * Addresses become unique per language. Existing content gets the site's
 * language, so nothing changes until a second language is added. Users get
 * their own admin language.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['pages', 'entries'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('locale', 12)->nullable()->after('id')->index();
                $table->uuid('translation_group')->nullable()->after('locale')->index();
                $table->unsignedBigInteger('translated_from_id')->nullable()->after('translation_group');
                $table->timestamp('source_updated_at')->nullable()->after('translated_from_id');
            });
        }

        $locale = $this->siteLocale();

        foreach (['pages', 'entries'] as $name) {
            DB::table($name)->update(['locale' => $locale]);
            DB::table($name)->orderBy('id')->pluck('id')->each(
                fn ($id) => DB::table($name)->where('id', $id)->update(['translation_group' => (string) Str::uuid()])
            );
        }

        Schema::table('pages', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->unique(['locale', 'slug']);
        });

        // The new index first: MySQL keeps the foreign key on content_type_id using it.
        Schema::table('entries', function (Blueprint $table) {
            $table->unique(['content_type_id', 'locale', 'slug']);
        });
        Schema::table('entries', function (Blueprint $table) {
            $table->dropUnique(['content_type_id', 'slug']);
        });

        // Per language: the type's prefix and names, e.g. {"en": {"prefix": "events", …}}.
        Schema::table('content_types', function (Blueprint $table) {
            $table->json('languages')->nullable()->after('settings');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 12)->nullable()->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('locale');
        });

        Schema::table('content_types', function (Blueprint $table) {
            $table->dropColumn('languages');
        });

        Schema::table('entries', function (Blueprint $table) {
            $table->unique(['content_type_id', 'slug']);
        });
        Schema::table('entries', function (Blueprint $table) {
            $table->dropUnique(['content_type_id', 'locale', 'slug']);
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->dropUnique(['locale', 'slug']);
            $table->unique('slug');
        });

        foreach (['pages', 'entries'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['locale']);
                $table->dropIndex(['translation_group']);
                $table->dropColumn(['locale', 'translation_group', 'translated_from_id', 'source_updated_at']);
            });
        }
    }

    private function siteLocale(): string
    {
        $value = DB::table('settings')->where('key', 'site.locale')->value('value');
        $locale = $value !== null ? json_decode($value, true) : null;

        return is_string($locale) && $locale !== '' ? $locale : (string) config('app.locale');
    }
};
