<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Protocol\JsonRpc;

/**
 * JSON-RPC 2.0 response envelope.
 *
 * Wraps either a success result or an error object, never both.
 */
final readonly class Response
{
    /**
     * @param array<string, mixed>|null $result Success payload (null when error)
     * @param array<string, mixed>|null $error  Error object (null when success)
     */
    private function __construct(
        public string|int|null $id,
        public ?array $result = null,
        public ?array $error = null,
    ) {}

    // ── Factories ────────────────────────────────────────────

    /**
     * Create a success response.
     *
     * @param array<string, mixed> $result
     */
    public static function success(string|int|null $id, array $result): self
    {
        return new self(id: $id, result: $result);
    }

    /**
     * Create an error response.
     */
    public static function error(
        string|int|null $id,
        int $code,
        string $message,
        mixed $data = null,
    ): self {
        $err = ['code' => $code, 'message' => $message];
        if ($data !== null) {
            $err['data'] = $data;
        }
        return new self(id: $id, error: $err);
    }

    /**
     * Create a parse error response (no id available).
     */
    public static function parseError(string $message = 'Parse error'): self
    {
        return self::error(null, ErrorCode::ParseError->value, $message);
    }

    /**
     * Create a method-not-found error response.
     */
    public static function methodNotFound(string|int|null $id, string $method): self
    {
        return self::error($id, ErrorCode::MethodNotFound->value, "Method not found: {$method}");
    }

    /**
     * Create an invalid-params error response.
     */
    public static function invalidParams(string|int|null $id, string $message): self
    {
        return self::error($id, ErrorCode::InvalidParams->value, $message);
    }

    /**
     * Create an internal-error response.
     */
    public static function internalError(string|int|null $id, string $message): self
    {
        return self::error($id, ErrorCode::InternalError->value, $message);
    }

    // ── Serialization ────────────────────────────────────────

    /**
     * Serialize to JSON-RPC 2.0 response array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $response = ['jsonrpc' => '2.0', 'id' => $this->id];

        if ($this->error !== null) {
            $response['error'] = $this->error;
        } else {
            $response['result'] = $this->result ?? [];
        }

        return $response;
    }
}
