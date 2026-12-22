<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Security;

use MonkeysLegion\Mcp\Support\JsonResponse;
use Psr\Http\Message\StreamInterface;

/** Read at most the configured JSON-RPC envelope size plus one byte. */
final readonly class HttpRequestBodyLimit
{
    public function __construct(private int $maxBytes = 1_048_576)
    {
        if ($maxBytes < 1 || $maxBytes >= PHP_INT_MAX) {
            throw new \InvalidArgumentException('MCP HTTP body limit must be positive and below PHP_INT_MAX.');
        }
    }

    public function fromStream(StreamInterface $stream): string|JsonResponse
    {
        try {
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            if ($stream->getSize() > $this->maxBytes) {
                return $this->tooLarge();
            }
            $body = '';
            while (!$stream->eof()) {
                $chunk = $stream->read(min(8192, $this->maxBytes + 1 - strlen($body)));
                if ($chunk === '' && !$stream->eof()) {
                    return $this->unreadable();
                }
                $body .= $chunk;
                if (strlen($body) > $this->maxBytes) {
                    return $this->tooLarge();
                }
            }
            return $body;
        } catch (\RuntimeException) {
            return $this->unreadable();
        }
    }

    public function fromSapi(?string $body): string|JsonResponse
    {
        $body ??= file_get_contents('php://input', length: $this->maxBytes + 1);
        if ($body === false) {
            return $this->unreadable();
        }
        return strlen($body) > $this->maxBytes ? $this->tooLarge() : $body;
    }

    private function tooLarge(): JsonResponse
    {
        return new JsonResponse('{"error":"Request body too large"}', 413, ['Cache-Control' => 'no-store']);
    }

    private function unreadable(): JsonResponse
    {
        return new JsonResponse('{"error":"Could not read request body"}', 400, ['Cache-Control' => 'no-store']);
    }
}
