<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Pages move from one Markdown field to a list of blocks. Existing content
 * becomes a single text block, so nothing changes on the site.
 */
return new class extends Migration
{
    private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->longText('blocks')->nullable()->after('content');
        });

        DB::table('pages')->whereNotNull('content')->orderBy('id')->each(function ($page) {
            if (trim($page->content) === '') {
                return;
            }

            DB::table('pages')->where('id', $page->id)->update(['blocks' => json_encode([
                ['id' => Str::lower(Str::random(8)), 'type' => 'text', 'data' => ['markdown' => $page->content]],
            ], self::FLAGS)]);
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn('content');
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->longText('content')->nullable()->after('slug');
        });

        // Text and headings survive the trip back; other blocks do not.
        DB::table('pages')->whereNotNull('blocks')->orderBy('id')->each(function ($page) {
            $markdown = [];

            foreach (json_decode($page->blocks, true) ?: [] as $block) {
                $data = $block['data'] ?? [];
                $markdown[] = match ($block['type'] ?? null) {
                    'text' => $data['markdown'] ?? '',
                    'heading' => str_repeat('#', (int) ($data['level'] ?? 2)).' '.($data['text'] ?? ''),
                    'image' => '!['.($data['alt'] ?? '').']('.($data['src'] ?? '').')',
                    'html' => $data['html'] ?? '',
                    default => '',
                };
            }

            DB::table('pages')->where('id', $page->id)->update(['content' => implode("\n\n", array_filter($markdown))]);
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn('blocks');
        });
    }
};
