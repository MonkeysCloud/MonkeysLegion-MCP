<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Middleware\Fixtures;

use MonkeysLegion\Mcp\Support\JsonResponse;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Fake PSR-15 handler that returns a default response.
 *
 * @internal Test fixture only.
 */
final class FakeHandler implements RequestHandlerInterface
{
    public bool $wasCalled = false;

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->wasCalled = true;
        return new JsonResponse('{"passthrough":true}', 200);
    }
}
