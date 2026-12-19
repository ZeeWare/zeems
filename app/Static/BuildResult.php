<?php

namespace App\Static;

final class BuildResult
{
    /**
     * @param  list<string>  $warnings
     */
    public function __construct(
        public readonly string $path,
        public readonly string $baseUrl,
        public readonly int $pages,
        public readonly int $files,
        public readonly float $seconds,
        public readonly array $warnings = [],
    ) {}
}
