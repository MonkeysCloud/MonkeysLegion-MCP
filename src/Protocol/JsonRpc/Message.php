<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Protocol\JsonRpc;

/**
 * JSON-RPC 2.0 incoming message (request or notification).
 */
final class Message
{
    /**
     * @param array<string, mixed> $params
     */
    public function __construct(
        public readonly string $method,
        public readonly array $params = [],
        public readonly string|int|null $id = null,
    ) {}

    // ── Computed Properties ──────────────────────────────────

    /**
     * Notifications have no id — they expect no response.
     */
    public bool $isNotification {
        get => $this->id === null;
    }

    /**
     * Requests have an id — they expect a response.
     */
    public bool $isRequest {
        get => $this->id !== null;
    }

    // ── Factory ──────────────────────────────────────────────

    /**
     * Parse a raw JSON-RPC message array into a Message.
     *
     * @param array<string, mixed> $data
     *
     * @throws \InvalidArgumentException On invalid message structure
     */
    public static function fromArray(array $data): self
    {
        if (!isset($data['method']) || !is_string($data['method'])) {
            throw new \InvalidArgumentException('JSON-RPC message must have a string "method" field');
        }

        $params = $data['params'] ?? [];
        if (!is_array($params)) {
            $params = [];
        }

        return new self(
            method: $data['method'],
            params: $params,
            id: $data['id'] ?? null,
        );
    }

    /**
     * Parse raw JSON string into one or more Messages.
     *
     * @return list<self>|self
     *
     * @throws \JsonException            On malformed JSON
     * @throws \InvalidArgumentException On invalid message structure
     */
    public static function fromJson(string $json): self|array
    {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        // Batch request — array of messages
        if (array_is_list($data)) {
            return array_map(self::fromArray(...), $data);
        }

        return self::fromArray($data);
    }
}
