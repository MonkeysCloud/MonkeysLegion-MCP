<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Resource;

use MonkeysLegion\Mcp\Resource\ResourceDefinition;
use MonkeysLegion\Mcp\Resource\ResourceTemplate;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ResourceDefinition::class)]
#[CoversClass(ResourceTemplate::class)]
final class ResourceTest extends TestCase
{
    // ── ResourceDefinition ───────────────────────────────────

    public function testStaticResourceRead(): void
    {
        $res = new ResourceDefinition(
            name: 'readme',
            uri: 'file:///README.md',
            mimeType: 'text/markdown',
            content: '# Hello',
        );

        $this->assertSame('# Hello', $res->read());
        $this->assertSame('readme', $res->name);
        $this->assertSame('file:///README.md', $res->uri);
        $this->assertSame('text/markdown', $res->mimeType);
    }

    public function testDynamicResourceRead(): void
    {
        $res = new ResourceDefinition(
            name: 'time',
            uri: 'app://time',
            provider: fn(array $params) => '2026-01-01T00:00:00Z',
        );

        $this->assertSame('2026-01-01T00:00:00Z', $res->read());
    }

    public function testDynamicResourceReceivesParams(): void
    {
        $res = new ResourceDefinition(
            name: 'user',
            uri: 'db://users/{id}',
            provider: fn(array $params) => "User: {$params['id']}",
        );

        $this->assertSame('User: 42', $res->read(['id' => '42']));
    }

    public function testEmptyContentWhenNoProviderOrContent(): void
    {
        $res = new ResourceDefinition(name: 'empty', uri: 'app://empty');
        $this->assertSame('', $res->read());
    }

    public function testToArray(): void
    {
        $res = new ResourceDefinition(
            name: 'config',
            uri: 'app://config',
            mimeType: 'application/json',
            description: 'App configuration',
        );

        $array = $res->toArray();
        $this->assertSame('config', $array['name']);
        $this->assertSame('app://config', $array['uri']);
        $this->assertSame('application/json', $array['mimeType']);
        $this->assertSame('App configuration', $array['description']);
    }

    public function testToArrayWithoutDescription(): void
    {
        $res   = new ResourceDefinition(name: 'x', uri: 'x://y');
        $array = $res->toArray();
        $this->assertArrayNotHasKey('description', $array);
    }

    // ── ResourceTemplate ─────────────────────────────────────

    public function testTemplateMatchesUri(): void
    {
        $template = new ResourceTemplate(
            uriTemplate: 'db://users/{id}',
            name: 'user',
        );

        $params = $template->match('db://users/42');
        $this->assertSame(['id' => '42'], $params);
    }

    public function testTemplateMatchesMultipleParams(): void
    {
        $template = new ResourceTemplate(
            uriTemplate: 'db://{table}/{id}',
            name: 'record',
        );

        $params = $template->match('db://orders/123');
        $this->assertSame(['table' => 'orders', 'id' => '123'], $params);
    }

    public function testTemplateNoMatch(): void
    {
        $template = new ResourceTemplate(
            uriTemplate: 'db://users/{id}',
            name: 'user',
        );

        $this->assertNull($template->match('db://orders/42'));
    }

    public function testTemplateParameterNames(): void
    {
        $template = new ResourceTemplate(
            uriTemplate: 'file:///{path}/{filename}',
            name: 'file',
        );

        $this->assertSame(['path', 'filename'], $template->parameterNames);
    }

    public function testTemplateToArray(): void
    {
        $template = new ResourceTemplate(
            uriTemplate: 'db://users/{id}',
            name: 'user',
            mimeType: 'application/json',
            description: 'Fetch a user',
        );

        $array = $template->toArray();
        $this->assertSame('user', $array['name']);
        $this->assertSame('db://users/{id}', $array['uriTemplate']);
        $this->assertSame('application/json', $array['mimeType']);
        $this->assertSame('Fetch a user', $array['description']);
    }

    public function testTemplateToArrayWithoutDescription(): void
    {
        $template = new ResourceTemplate(uriTemplate: 'x://{y}', name: 'x');
        $array    = $template->toArray();
        $this->assertArrayNotHasKey('description', $array);
    }
}
