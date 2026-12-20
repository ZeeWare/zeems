<?php

namespace App\Console\Commands;

use App\Installer\InstallState;
use App\Mcp\Context;
use App\Mcp\Server;
use App\Models\AccessToken;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The MCP server over stdio, for AI clients on the same machine: one
 * JSON-RPC message per line in, one answer per line out. Authenticated with a
 * personal access token, like the HTTP server, so the assistant has the same
 * role and its calls are logged the same way.
 *
 *   {"command": "php", "args": ["artisan", "zeems:mcp"], "env": {"ZEEMS_MCP_TOKEN": "zeems_…"}}
 */
class McpCommand extends Command
{
    protected $signature = 'zeems:mcp {--token= : A personal access token (default: the ZEEMS_MCP_TOKEN environment variable)}';

    protected $description = 'Run the MCP server over stdio, for AI assistants';

    public function handle(Server $server): int
    {
        if (! InstallState::fromConfig()->isInstalled()) {
            $this->error('ZeeMS is not installed yet.');

            return self::FAILURE;
        }

        $plain = (string) ($this->option('token') ?: getenv('ZEEMS_MCP_TOKEN'));
        $token = $plain !== '' ? AccessToken::findValid($plain) : null;

        if ($token === null) {
            // stderr: stdout is only for the protocol.
            $this->output->getErrorStyle()->writeln('A valid personal access token is needed: create one under My account in the admin, and pass it with --token or ZEEMS_MCP_TOKEN.');

            return self::FAILURE;
        }

        $context = new Context($token->user, $token, 'stdio');
        $input = app()->bound('zeems.mcp.stdin') ? app('zeems.mcp.stdin') : fopen('php://stdin', 'r');

        while (($line = fgets($input)) !== false) {
            if (trim($line) === '') {
                continue;
            }

            // A token can expire or be revoked while the server runs.
            if (! AccessToken::findValid($plain)) {
                $this->output->getErrorStyle()->writeln('The access token is no longer valid.');

                return self::FAILURE;
            }

            $token->touchUsed();
            $message = json_decode($line, true);
            $answer = json_last_error() !== JSON_ERROR_NONE ? Server::parseError() : $server->handle($message, $context);

            if ($answer !== null) {
                $this->output->writeln(json_encode($answer, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), OutputInterface::OUTPUT_RAW);
            }
        }

        return self::SUCCESS;
    }
}
