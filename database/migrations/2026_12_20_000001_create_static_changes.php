<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What changed since the last static build, so the next one renders only that. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('static_changes', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->json('data')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('static_changes');
    }
};
