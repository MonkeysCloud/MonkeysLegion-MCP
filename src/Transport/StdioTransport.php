<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Transport;

use MonkeysLegion\Mcp\Server\McpServer;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Stdio transport — reads newline-delimited JSON from STDIN, writes to STDOUT.
 *
 * Ideal for local AI tool integrations (Claude Desktop, etc.).
 * Runs a blocking loop until the input stream is closed.
 */
final class StdioTransport implements TransportInterface
{
    /** @var resource Input stream */
    private readonly mixed $input;

    /** @var resource Output stream */
    private readonly mixed $output;

    /**
     * @param resource|null $input  Input stream (defaults to STDIN)
     * @param resource|null $output Output stream (defaults to STDOUT)
     */
    public function __construct(
        mixed $input = null,
        mixed $output = null,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
        $this->input  = $input ?? STDIN;
        $this->output = $output ?? STDOUT;
    }

    public function start(McpServer $server): void
    {
        $this->logger->info('MCP stdio transport started');

        while (($line = fgets($this->input)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $this->logger->debug("MCP stdin received: {$line}");

            $response = $server->handleJson($line);

            fwrite($this->output, $response . "\n");
            if (is_resource($this->output)) {
                fflush($this->output);
            }

            $this->logger->debug("MCP stdout sent: {$response}");
        }

        $this->logger->info('MCP stdio transport stopped');
    }
}
