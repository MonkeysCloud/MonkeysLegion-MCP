<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Prompt;

use MonkeysLegion\Mcp\Prompt\PromptDefinition;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PromptDefinition::class)]
final class PromptDefinitionTest extends TestCase
{
    private function makePrompt(): PromptDefinition
    {
        return new PromptDefinition(
            name: 'code_review',
            description: 'Review code for best practices',
            arguments: [
                'language' => ['description' => 'Programming language', 'required' => true],
                'style'    => ['description' => 'Review style', 'required' => false],
            ],
            messages: [
                ['role' => 'system', 'content' => ['type' => 'text', 'text' => 'You are a {language} expert.']],
                ['role' => 'user', 'content' => ['type' => 'text', 'text' => 'Please review with {style} style.']],
            ],
        );
    }

    public function testResolveReplacesPlaceholders(): void
    {
        $prompt = $this->makePrompt();
        $resolved = $prompt->resolve(['language' => 'PHP', 'style' => 'strict']);

        $this->assertCount(2, $resolved);
        $this->assertSame('You are a PHP expert.', $resolved[0]['content']['text']);
        $this->assertSame('Please review with strict style.', $resolved[1]['content']['text']);
    }

    public function testResolveWithMissingArgumentKeepsPlaceholder(): void
    {
        $prompt   = $this->makePrompt();
        $resolved = $prompt->resolve(['language' => 'Go']);

        $this->assertSame('You are a Go expert.', $resolved[0]['content']['text']);
        $this->assertSame('Please review with {style} style.', $resolved[1]['content']['text']);
    }

    public function testResolveWithEmptyArguments(): void
    {
        $prompt   = $this->makePrompt();
        $resolved = $prompt->resolve();

        $this->assertSame('You are a {language} expert.', $resolved[0]['content']['text']);
    }

    public function testResolvePreservesRoles(): void
    {
        $prompt   = $this->makePrompt();
        $resolved = $prompt->resolve(['language' => 'PHP', 'style' => 'relaxed']);

        $this->assertSame('system', $resolved[0]['role']);
        $this->assertSame('user', $resolved[1]['role']);
    }

    public function testResolvePreservesTypedContentAndInterpolatesEmbeddedResource(): void
    {
        $image = ['type' => 'image', 'data' => 'eA==', 'mimeType' => 'image/png'];
        $prompt = new PromptDefinition('attachments', 'Typed content', messages: [
            ['role' => 'user', 'content' => $image],
            ['role' => 'user', 'content' => ['type' => 'resource', 'resource' => [
                'uri' => 'test://{id}', 'text' => 'Item {id}', 'mimeType' => 'text/plain',
            ]]],
        ]);
        $result = $prompt->resolve(['id' => '42']);
        self::assertSame($image, $result[0]['content']);
        self::assertSame(['uri' => 'test://42', 'text' => 'Item 42', 'mimeType' => 'text/plain'], $result[1]['content']['resource']);
    }

    public function testToArray(): void
    {
        $prompt = $this->makePrompt();
        $array  = $prompt->toArray();

        $this->assertSame('code_review', $array['name']);
        $this->assertSame('Review code for best practices', $array['description']);
        $this->assertCount(2, $array['arguments']);

        $this->assertSame('language', $array['arguments'][0]['name']);
        $this->assertTrue($array['arguments'][0]['required']);
        $this->assertSame('style', $array['arguments'][1]['name']);
        $this->assertFalse($array['arguments'][1]['required']);
    }

    public function testToArrayEmptyArguments(): void
    {
        $prompt = new PromptDefinition(
            name: 'simple',
            description: 'Simple prompt',
        );
        $array = $prompt->toArray();

        $this->assertSame([], $array['arguments']);
    }

    public function testReadonlyProperties(): void
    {
        $prompt = $this->makePrompt();
        $this->assertSame('code_review', $prompt->name);
        $this->assertSame('Review code for best practices', $prompt->description);
        $this->assertCount(2, $prompt->arguments);
        $this->assertCount(2, $prompt->messages);
    }
}
