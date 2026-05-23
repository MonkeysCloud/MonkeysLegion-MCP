<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Client;

use MonkeysLegion\Mcp\Exceptions\TransportException;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Stdio MCP Client — spawns an MCP server as a subprocess and communicates via stdin/stdout.
 *
 * Useful for local tool integrations where the MCP server runs as a CLI process.
 */
final class StdioClient
{
    /** @var resource|null */
    private mixed $process = null;

    /** @var array<int, resource> */
    private array $pipes = [];

    /** @var string Negotiated protocol version */
    private string $protocolVersion = '2025-03-26';

    public function __construct(
        private readonly string $command,
        private readonly float $timeout = 30.0,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    /**
     * Start the subprocess.
     */
    public function start(): void
    {
        $descriptors = [
            0 => ['pipe', 'r'], // stdin  (parent writes, child reads)
            1 => ['pipe', 'w'], // stdout (child writes, parent reads)
            2 => ['pipe', 'w'], // stderr (child writes, parent reads)
        ];

        $this->process = proc_open($this->command, $descriptors, $this->pipes);

        if (!is_resource($this->process)) {
            throw new TransportException("Failed to start MCP server process: {$this->command}");
        }

        // Set stdout to non-blocking for reads with timeout
        stream_set_blocking($this->pipes[1], false);

        $this->logger->info("MCP stdio client started: {$this->command}");
    }

    /**
     * Initialize the MCP session.
     *
     * @return array<string, mixed>
     */
    public function initialize(): array
    {
        $result = $this->send('initialize', [
            'protocolVersion' => '2025-03-26',
            'capabilities'    => new \stdClass(),
            'clientInfo'      => [
                'name'    => 'MonkeysLegion-MCP-StdioClient',
                'version' => '1.0.0',
            ],
        ]);

        if (isset($result['protocolVersion'])) {
            $this->protocolVersion = $result['protocolVersion'];
        }

        return $result;
    }

    /**
     * List available tools.
     *
     * @return list<array<string, mixed>>
     */
    public function listTools(): array
    {
        $result = $this->send('tools/list');
        return $result['tools'] ?? [];
    }

    /**
     * Call a tool.
     *
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function callTool(string $name, array $arguments = []): array
    {
        return $this->send('tools/call', [
            'name'      => $name,
            'arguments' => (object) $arguments,
        ]);
    }

    /**
     * Ping the server.
     *
     * @return array<string, mixed>
     */
    public function ping(): array
    {
        return $this->send('ping');
    }

    /**
     * Stop the subprocess.
     */
    public function stop(): void
    {
        if ($this->process !== null) {
            foreach ($this->pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
            $this->pipes   = [];

            $this->logger->info('MCP stdio client stopped');
        }
    }

    public function protocolVersion(): string
    {
        return $this->protocolVersion;
    }

    public function __destruct()
    {
        $this->stop();
    }

    /**
     * Send a JSON-RPC request via stdin and read the response from stdout.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function send(string $method, array $params = []): array
    {
        if ($this->process === null || !is_resource($this->process)) {
            throw new TransportException('MCP server process is not running');
        }

        $payload = json_encode([
            'jsonrpc' => '2.0',
            'id'      => bin2hex(random_bytes(8)),
            'method'  => $method,
            'params'  => $params !== [] ? (object) $params : new \stdClass(),
        ], JSON_THROW_ON_ERROR);

        // Write to stdin
        fwrite($this->pipes[0], $payload . "\n");
        fflush($this->pipes[0]);

        $this->logger->debug("MCP stdio sent: {$payload}");

        // Read response from stdout with timeout
        $response = $this->readLine();

        $this->logger->debug("MCP stdio received: {$response}");

        $decoded = json_decode($response, true, 512, JSON_THROW_ON_ERROR);

        if (isset($decoded['error'])) {
            $errMsg = $decoded['error']['message'] ?? 'Unknown MCP error';
            throw new TransportException("MCP error: {$errMsg}");
        }

        return $decoded['result'] ?? [];
    }

    /**
     * Read a line from stdout with timeout.
     */
    private function readLine(): string
    {
        $deadline = microtime(true) + $this->timeout;
        $buffer   = '';

        while (microtime(true) < $deadline) {
            $chunk = fgets($this->pipes[1]);
            if ($chunk !== false) {
                $buffer .= $chunk;
                if (str_ends_with(trim($buffer), '}')) {
                    return trim($buffer);
                }
            }
            usleep(10_000); // 10ms polling
        }

        throw new TransportException('MCP stdio read timeout');
    }
}
