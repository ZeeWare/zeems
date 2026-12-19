<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Custom content types (events, products, posts …) and their entries. Field
 * values are stored as JSON, so a new type or field needs no migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_types', function (Blueprint $table) {
            $table->id();
            $table->string('handle', 50)->unique();
            $table->string('name', 100);
            $table->string('name_plural', 100);
            $table->string('prefix', 100)->unique();
            $table->json('fields');
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_type_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug', 190);
            $table->string('status', 20)->default('draft')->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('fields')->nullable();
            $table->json('blocks')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->string('canonical_url')->nullable();
            $table->boolean('noindex')->default(false);
            $table->string('og_image')->nullable();
            $table->timestamps();

            $table->unique(['content_type_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entries');
        Schema::dropIfExists('content_types');
    }
};
