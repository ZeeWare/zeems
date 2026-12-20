<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Changes AI assistants propose, for pages and now also for entries of
 * content types: page_proposals becomes proposals, with either a page_id or
 * an entry_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('page_proposals', 'proposals');

        Schema::table('proposals', function (Blueprint $table) {
            $table->foreignId('page_id')->nullable()->change();
            $table->foreignId('entry_id')->nullable()->after('page_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('entry_id');
        });

        Schema::rename('proposals', 'page_proposals');
    }
};
