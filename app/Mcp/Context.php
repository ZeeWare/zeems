<?php

namespace App\Mcp;

use App\Models\AccessToken;
use App\Models\AiActivity;
use App\Models\User;

/** Who is calling the MCP server, and what the current tool call did, for the log. */
class Context
{
    public string $outcome = AiActivity::OK;

    public ?string $message = null;

    public ?string $subjectType = null;

    public ?int $subjectId = null;

    public function __construct(
        public readonly User $user,
        public readonly ?AccessToken $token = null,
        public readonly string $transport = 'http',
    ) {}

    /** What the tool call was about, for the log. */
    public function subject(string $type, ?int $id): void
    {
        $this->subjectType = $type;
        $this->subjectId = $id;
    }

    /** The change was saved for review instead of made. */
    public function proposed(string $message): void
    {
        $this->outcome = AiActivity::PROPOSED;
        $this->message = $message;
    }

    public function reset(): void
    {
        $this->outcome = AiActivity::OK;
        $this->message = $this->subjectType = null;
        $this->subjectId = null;
    }
}
