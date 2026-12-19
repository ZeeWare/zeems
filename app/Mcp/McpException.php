<?php

namespace App\Mcp;

use RuntimeException;

/** A JSON-RPC error: the request itself is wrong (unknown method, bad parameters). */
class McpException extends RuntimeException
{
    public const PARSE_ERROR = -32700;

    public const INVALID_REQUEST = -32600;

    public const METHOD_NOT_FOUND = -32601;

    public const INVALID_PARAMS = -32602;

    public const INTERNAL_ERROR = -32603;

    /** Not part of JSON-RPC: a resource that does not exist (as in the MCP specification). */
    public const RESOURCE_NOT_FOUND = -32002;
}
