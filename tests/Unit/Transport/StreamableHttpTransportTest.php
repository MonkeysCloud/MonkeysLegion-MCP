<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Transport;

use MonkeysLegion\Mcp\Exceptions\HttpAccessDeniedException;
use MonkeysLegion\Mcp\Protocol\ServerInfo;
use MonkeysLegion\Mcp\Security\HttpAccessPolicy;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Transport\StreamableHttpTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

#[CoversClass(StreamableHttpTransport::class)]
final class StreamableHttpTransportTest extends TestCase
{
    private const PING = '{"jsonrpc":"2.0","id":1,"method":"ping"}';

    public function testDirectPostWithExplicitHeadersDoesNotInheritGlobalCredentials(): void
    {
        $previous = $_SERVER;
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer test-token';
        $transport = new StreamableHttpTransport(accessPolicy: new HttpAccessPolicy('test-token'));

        try {
            $transport->handlePost($this->server(), self::PING, []);
            $this->fail('Expected an HTTP access denial');
        } catch (HttpAccessDeniedException $e) {
            $this->assertSame(401, $e->response->getStatusCode());
            $this->assertSame('Bearer', $e->response->getHeaderLine('WWW-Authenticate'));
        } finally {
            $_SERVER = $previous;
        }
    }

    public function testDirectPostAcceptsAnAuthorizedClientWithAnApprovedOrigin(): void
    {
        $transport = new StreamableHttpTransport(accessPolicy: new HttpAccessPolicy('test-token', ['https://app.example']));
        $response = $transport->handlePost($this->server(), self::PING, [
            'Authorization' => 'Bearer test-token',
            'Origin' => 'https://app.example',
        ]);

        $this->assertSame([], json_decode($response, true, flags: JSON_THROW_ON_ERROR)['result']);
    }

    public function testDirectPostEnforcesBodyLimitWithExplicitHeaders(): void
    {
        $transport = new StreamableHttpTransport(
            accessPolicy: new HttpAccessPolicy('test-token'),
            bodyLimit: new \MonkeysLegion\Mcp\Security\HttpRequestBodyLimit(strlen(self::PING)),
        );
        $headers = ['Authorization' => 'Bearer test-token'];
        self::assertSame(1, json_decode($transport->handlePost($this->server(), self::PING, $headers), true)['id']);
        try {
            $transport->handlePost($this->server(), self::PING . ' ', $headers);
            self::fail('Expected HTTP 413');
        } catch (HttpAccessDeniedException $error) {
            self::assertSame(413, $error->response->getStatusCode());
        }
    }

    #[RunInSeparateProcess]
    #[DataProvider('sapiRequests')]
    public function testSapiPathsEnforceAccessPolicy(string $entryPoint, string $method, array $headers, int $status): void
    {
        $_SERVER = ['REQUEST_METHOD' => $method] + $headers;
        $transport = new StreamableHttpTransport(accessPolicy: new HttpAccessPolicy('test-token', ['https://app.example']));
        $server = $this->server();

        ob_start();
        try {
            $transport->$entryPoint($server);
        } finally {
            $body = ob_get_clean();
        }

        $this->assertSame($status, http_response_code());
        $this->assertArrayHasKey('error', json_decode((string) $body, true, flags: JSON_THROW_ON_ERROR));
    }

    public static function sapiRequests(): iterable
    {
        yield 'POST requires auth' => ['handleRequest', 'POST', [], 401];
        yield 'GET requires auth' => ['handleGet', 'GET', [], 401];
        yield 'POST checks Origin before reading body' => ['handlePost', 'POST', ['HTTP_AUTHORIZATION' => 'Bearer test-token', 'HTTP_ORIGIN' => 'https://other.example'], 403];
        yield 'GET checks Origin' => ['handleRequest', 'GET', ['HTTP_AUTHORIZATION' => 'Bearer test-token', 'HTTP_ORIGIN' => 'https://other.example'], 403];
        yield 'authorized POST reaches body validation' => ['handleRequest', 'POST', ['HTTP_AUTHORIZATION' => 'Bearer test-token', 'HTTP_ORIGIN' => 'https://app.example'], 400];
    }

    private function server(): McpServer
    {
        return new McpServer(new ServerInfo('Test', '1.0.0'));
    }
}
