<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Tests\Unit\Protocol;

use MonkeysLegion\Mcp\Protocol\ProtocolVersion;
use MonkeysLegion\Mcp\Protocol\ServerInfo;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProtocolVersion::class)]
#[CoversClass(ServerInfo::class)]
final class ProtocolTest extends TestCase
{
    // ── ProtocolVersion ──────────────────────────────────────

    public function testLatestVersion(): void
    {
        $this->assertSame('2025-03-26', ProtocolVersion::LATEST);
    }

    public function testV2024SupportsPrompts(): void
    {
        $this->assertFalse(ProtocolVersion::V_2024_11_05->supportsPrompts());
    }

    public function testV2025SupportsPrompts(): void
    {
        $this->assertTrue(ProtocolVersion::V_2025_03_26->supportsPrompts());
    }

    public function testV2024SupportsStreamableHttp(): void
    {
        $this->assertFalse(ProtocolVersion::V_2024_11_05->supportsStreamableHttp());
    }

    public function testV2025SupportsStreamableHttp(): void
    {
        $this->assertTrue(ProtocolVersion::V_2025_03_26->supportsStreamableHttp());
    }

    public function testLabel(): void
    {
        $this->assertStringContainsString('initial', ProtocolVersion::V_2024_11_05->label());
        $this->assertStringContainsString('Streamable', ProtocolVersion::V_2025_03_26->label());
    }

    public function testTryResolveValid(): void
    {
        $this->assertSame(ProtocolVersion::V_2025_03_26, ProtocolVersion::tryResolve('2025-03-26'));
    }

    public function testTryResolveInvalid(): void
    {
        $this->assertNull(ProtocolVersion::tryResolve('9999-99-99'));
    }

    public function testNegotiateValid(): void
    {
        $this->assertSame(ProtocolVersion::V_2024_11_05, ProtocolVersion::negotiate('2024-11-05'));
    }

    public function testNegotiateInvalidFallsBackToLatest(): void
    {
        $this->assertSame(ProtocolVersion::V_2025_03_26, ProtocolVersion::negotiate('unknown'));
    }

    public function testCases(): void
    {
        $cases = ProtocolVersion::cases();
        $this->assertCount(2, $cases);
    }

    // ── ServerInfo ───────────────────────────────────────────

    public function testServerInfoDefaults(): void
    {
        $info = new ServerInfo();
        $this->assertSame('MonkeysLegion-MCP', $info->name);
        $this->assertSame('1.0.0', $info->version);
    }

    public function testServerInfoCustom(): void
    {
        $info = new ServerInfo('MyApp', '2.5.0');
        $this->assertSame('MyApp', $info->name);
        $this->assertSame('2.5.0', $info->version);
    }

    public function testServerInfoToArray(): void
    {
        $info  = new ServerInfo('Test', '3.0');
        $array = $info->toArray();

        $this->assertSame(['name' => 'Test', 'version' => '3.0'], $array);
    }
}
