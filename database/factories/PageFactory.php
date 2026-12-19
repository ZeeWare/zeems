<?php

namespace Database\Factories;

use App\Blocks\BlockRenderer;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    public function definition(): array
    {
        $title = rtrim(fake()->sentence(3), '.');

        return [
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(4)),
            'blocks' => BlockRenderer::fromMarkdown(fake()->paragraphs(2, true)),
            'status' => Page::STATUS_PUBLISHED,
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => Page::STATUS_DRAFT, 'published_at' => null]);
    }
}
