<?php

namespace App\Static;

final class BuildResult
{
    /**
     * @param  list<string>  $warnings
     * @param  array<string, string>  $sites  Languages with their own domain: host => the folder their site was built in.
     */
    public function __construct(
        public readonly string $path,
        public readonly string $baseUrl,
        public readonly int $pages,
        public readonly int $files,
        public readonly float $seconds,
        public readonly array $warnings = [],
        public readonly array $sites = [],
    ) {}
}
