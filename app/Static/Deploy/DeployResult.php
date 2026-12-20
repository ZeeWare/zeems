<?php

namespace App\Static\Deploy;

final class DeployResult
{
    public function __construct(
        public readonly int $uploaded,
        public readonly int $deleted,
        public readonly int $unchanged,
        public readonly int $bytes,
        public readonly float $seconds = 0,
        /** Where this deploy can be seen, when the target says (Cloudflare Pages). */
        public readonly ?string $url = null,
    ) {}

    public function withSeconds(float $seconds): self
    {
        return new self($this->uploaded, $this->deleted, $this->unchanged, $this->bytes, $seconds, $this->url);
    }
}
