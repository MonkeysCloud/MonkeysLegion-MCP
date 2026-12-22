<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Resource;

/**
 * Definition of an MCP resource — read-only data exposed to AI clients.
 */
final class ResourceDefinition
{
    /** @var (callable(array<string, string>): string)|null */
    private readonly mixed $provider;

    /**
     * @param string      $name        Resource name
     * @param string      $uri         Resource URI identifier
     * @param string      $mimeType    Content MIME type
     * @param string|null $description Human-readable description
     * @param string|null $content     Static content (null if using a provider)
     * @param callable|null $provider  Dynamic content provider callable
     */
    public function __construct(
        public readonly string $name,
        public readonly string $uri,
        public readonly string $mimeType = 'text/plain',
        public readonly ?string $description = null,
        public readonly ?string $content = null,
        ?callable $provider = null,
        public readonly bool $binary = false,
    ) {
        $this->provider = $provider;
    }

    /**
     * Read the resource content.
     *
     * @param array<string, string> $params Template parameters (for dynamic resources)
     */
    public function read(array $params = []): string
    {
        if ($this->provider !== null) {
            return ($this->provider)($params);
        }

        return $this->content ?? '';
    }

    /** @return array{uri:string,mimeType:string,text?:string,blob?:string} */
    public function contents(): array
    {
        $content = $this->read();
        return ['uri' => $this->uri, 'mimeType' => $this->mimeType]
            + ($this->binary ? ['blob' => base64_encode($content)] : ['text' => $content]);
    }

    /**
     * Serialize to MCP resources/list format.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [
            'name'     => $this->name,
            'uri'      => $this->uri,
            'mimeType' => $this->mimeType,
        ];

        if ($this->description !== null) {
            $result['description'] = $this->description;
        }

        return $result;
    }
}
