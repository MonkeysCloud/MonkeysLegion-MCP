<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tool;

/**
 * Result returned by an MCP tool execution.
 *
 * Contains one or more content blocks (text, image, etc.) and an error flag.
 */
final readonly class ToolResult
{
    /**
     * @param list<array<string, mixed>> $content Content blocks
     * @param bool                       $isError Whether the tool execution failed
     */
    public function __construct(
        public array $content,
        public bool $isError = false,
    ) {}

    // ── Factories ────────────────────────────────────────────

    /**
     * Create a text result.
     */
    public static function text(string $text): self
    {
        return new self(
            content: [['type' => 'text', 'text' => $text]],
        );
    }

    /**
     * Create a JSON result (serialized to text).
     */
    public static function json(mixed $data): self
    {
        return new self(
            content: [['type' => 'text', 'text' => json_encode($data, JSON_THROW_ON_ERROR)]],
        );
    }

    /**
     * Create an error result.
     */
    public static function error(string $message): self
    {
        return new self(
            content: [['type' => 'text', 'text' => $message]],
            isError: true,
        );
    }

    /**
     * Create a base64-encoded image result.
     */
    public static function image(string $base64Data, string $mimeType = 'image/png'): self
    {
        return new self(
            content: [['type' => 'image', 'data' => $base64Data, 'mimeType' => $mimeType]],
        );
    }

    /**
     * Serialize to MCP tools/call result format.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'content' => $this->content,
            'isError' => $this->isError,
        ];
    }
}
