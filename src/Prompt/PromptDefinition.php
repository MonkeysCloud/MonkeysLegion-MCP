<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Prompt;

/**
 * Definition of an MCP prompt — a reusable template with argument placeholders.
 */
final readonly class PromptDefinition
{
    /**
     * @param string                                                    $name        Prompt name
     * @param string                                                    $description Human-readable description
     * @param array<string, array{description: string, required?: bool}> $arguments   Named arguments with metadata
     * @param list<array{role: string, content: array{type: string, text: string}}> $messages Template messages
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $arguments = [],
        public array $messages = [],
    ) {}

    /**
     * Resolve the prompt by replacing {placeholder} tokens with argument values.
     *
     * @param array<string, string> $values
     * @return list<array{role: string, content: array{type: string, text: string}}>
     */
    public function resolve(array $values = []): array
    {
        $resolved = [];
        foreach ($this->messages as $msg) {
            $text = $msg['content']['text'] ?? '';
            foreach ($values as $key => $value) {
                $text = str_replace("{{$key}}", $value, $text);
            }
            $resolved[] = [
                'role'    => $msg['role'],
                'content' => ['type' => 'text', 'text' => $text],
            ];
        }
        return $resolved;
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
