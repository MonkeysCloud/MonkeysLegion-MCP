<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Resource;

/**
 * URI template for dynamic MCP resources.
 *
 * Supports templates like `file:///{path}` or `db://users/{id}`.
 * Extracts named parameters from actual URIs.
 */
final readonly class ResourceTemplate
{
    /** @var list<string> Parameter names extracted from the template */
    public array $parameterNames;

    /** @var string Regex pattern compiled from the template */
    private string $pattern;

    public function __construct(
        public string $uriTemplate,
        public string $name,
        public string $mimeType = 'text/plain',
        public ?string $description = null,
    ) {
        // Extract parameter names from {param} placeholders
        preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)}/', $this->uriTemplate, $matches);
        $this->parameterNames = $matches[1];

        // Build regex pattern: replace {param} with named capture groups
        $pattern = preg_quote($this->uriTemplate, '#');
        $pattern = preg_replace(
            '/\\\{([a-zA-Z_][a-zA-Z0-9_]*)\\\}/',
            '(?P<$1>[^/]+)',
            $pattern,
        );
        $this->pattern = "#^{$pattern}$#";
    }

    /**
     * Check if a URI matches this template and extract parameters.
     *
     * @return array<string, string>|null Extracted parameters or null if no match
     */
    public function match(string $uri): ?array
    {
        if (!preg_match($this->pattern, $uri, $matches)) {
            return null;
        }

        $params = [];
        foreach ($this->parameterNames as $name) {
            $params[$name] = $matches[$name] ?? '';
        }

        return $params;
    }

    /**
     * Serialize to MCP resources/templates/list format.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [
            'name'        => $this->name,
            'uriTemplate' => $this->uriTemplate,
            'mimeType'    => $this->mimeType,
        ];

        if ($this->description !== null) {
            $result['description'] = $this->description;
        }

        return $result;
    }
}
