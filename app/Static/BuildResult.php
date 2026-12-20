<?php

namespace App\Static;

final class BuildResult
{
    /**
     * @param  list<string>  $warnings
     * @param  array<string, string>  $sites  Languages with their own domain: host => the folder their site was built in.
     * @param  bool  $incremental  Only what changed was rendered; $pages counts those, $files the files written.
     * @param  string|null  $fullReason  Why the whole site was rendered, when an incremental build was possible to ask for.
     */
    public function __construct(
        public readonly string $path,
        public readonly string $baseUrl,
        public readonly int $pages,
        public readonly int $files,
        public readonly float $seconds,
        public readonly array $warnings = [],
        public readonly array $sites = [],
        public readonly bool $incremental = false,
        public readonly int $removed = 0,
        public readonly ?string $fullReason = null,
    ) {}
}
