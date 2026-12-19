<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The MCP server: personal access tokens, a log of what AI assistants did,
 * changes to published pages waiting for review, and store installs waiting
 * for an administrator.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('token_hash', 64)->unique();
            // The first characters, to tell tokens apart in the admin.
            $table->string('prefix', 16);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_activity', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('access_token_id')->nullable()->constrained()->nullOnDelete();
            $table->string('token_name', 100)->nullable();
            $table->string('tool', 100);
            $table->json('arguments')->nullable();
            $table->string('outcome', 20);
            $table->string('message', 1000)->nullable();
            $table->string('subject_type', 50)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('page_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('access_token_id')->nullable()->constrained()->nullOnDelete();
            $table->json('changes');
            $table->string('note', 1000)->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('store_requests', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('slug', 64);
            $table->string('action', 20)->default('install');
            $table->string('reason', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('access_token_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_requests');
        Schema::dropIfExists('page_proposals');
        Schema::dropIfExists('ai_activity');
        Schema::dropIfExists('access_tokens');
    }
};
