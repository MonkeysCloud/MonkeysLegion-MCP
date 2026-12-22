<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Prompt;

use Closure;
use Mcp\Schema\Result\InputRequiredResult;
use Mcp\Server\ClientGateway;

/**
 * Definition of an MCP prompt — a reusable template with argument placeholders.
 */
final readonly class PromptDefinition
{
    /**
     * @param string                                                    $name        Prompt name
     * @param string                                                    $description Human-readable description
     * @param array<string, array{description: string, required?: bool}> $arguments   Named arguments with metadata
     * @param list<array{role: string, content: array<string, mixed>}> $messages Template messages
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $arguments = [],
        public array $messages = [],
        /** @var (Closure(array<string, string>, ClientGateway): (array|InputRequiredResult))|null */
        public ?Closure $gatewayHandler = null,
    ) {}

    /**
     * Resolve the prompt by replacing {placeholder} tokens with argument values.
     *
     * @param array<string, string> $values
     * @return list<array{role: string, content: array<string, mixed>}>
     */
    public function resolve(array $values = []): array
    {
        $resolved = [];
        foreach ($this->messages as $msg) {
            $content = $msg['content'];
            foreach ($values as $key => $value) {
                if (($content['type'] ?? null) === 'text' && isset($content['text'])) {
                    $content['text'] = str_replace("{{$key}}", $value, $content['text']);
                } elseif (($content['type'] ?? null) === 'resource') {
                    foreach (['uri', 'text'] as $field) {
                        if (isset($content['resource'][$field])) {
                            $content['resource'][$field] = str_replace("{{$key}}", $value, $content['resource'][$field]);
                        }
                    }
                }
            }
            $resolved[] = ['role' => $msg['role'], 'content' => $content];
        }
        return $resolved;
    }

    /** @internal Invoked only on the SDK gateway path. */
    public function resolveWithGateway(array $arguments, ClientGateway $gateway): array|InputRequiredResult
    {
        if ($this->gatewayHandler === null) {
            return $this->resolve($arguments);
        }
        return ($this->gatewayHandler)($arguments, $gateway);
    }

    /**
     * Serialize to MCP prompts/list format.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name'        => $this->name,
            'description' => $this->description,
            'arguments'   => array_map(
                fn(string $key, array $arg): array => [
                    'name'        => $key,
                    'description' => $arg['description'],
                    'required'    => $arg['required'] ?? false,
                ],
                array_keys($this->arguments),
                $this->arguments,
            ),
        ];
    }
}
