<?php

namespace App\Mcp;

use App\Models\AiActivity;
use RuntimeException;

/**
 * A tool that cannot do what was asked. The message goes back to the AI
 * assistant as the tool's result (isError), so it can correct itself or
 * explain to the person.
 */
class ToolError extends RuntimeException
{
    public function __construct(string $message, public readonly string $outcome = AiActivity::ERROR)
    {
        parent::__construct($message);
    }

    public static function denied(string $message): self
    {
        return new self($message, AiActivity::DENIED);
    }
}
