<?php

namespace App\Blocks;

use App\Languages\Languages;
use Illuminate\Support\Str;

/** State shared by the blocks of one page while it renders. */
class RenderContext
{
    /** @var array<string, true> */
    private array $anchors = [];

    /** @var array<string, true> */
    private array $flags = [];

    /** A unique id for a heading, so it can be linked to: "#opening-hours". */
    public function anchor(string $text): string
    {
        $base = Str::slug($text) ?: 'section';
        $anchor = $base;
        $i = 2;

        while (isset($this->anchors[$anchor])) {
            $anchor = $base.'-'.$i++;
        }

        $this->anchors[$anchor] = true;

        return $anchor;
    }

    /** The language the page is shown in, such as "sv": for blocks with texts or dates of their own. */
    public function locale(): string
    {
        return Languages::currentCode();
    }

    /** Remembers that something happened, such as a block needing a script. */
    public function flag(string $name): void
    {
        $this->flags[$name] = true;
    }

    public function has(string $name): bool
    {
        return isset($this->flags[$name]);
    }
}
