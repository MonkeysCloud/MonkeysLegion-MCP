<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Protocol;

/**
 * MCP protocol versions supported by this implementation.
 */
enum ProtocolVersion: string
{
    case V_2024_11_05 = '2024-11-05';
    case V_2025_03_26 = '2025-03-26';

    public const string LATEST = '2025-03-26';

    /**
     * Whether this version supports the prompts primitive.
     */
    public function supportsPrompts(): bool
    {
        return $this !== self::V_2024_11_05;
    }

    /**
     * Whether this version supports Streamable HTTP transport.
     */
    public function supportsStreamableHttp(): bool
    {
        return $this !== self::V_2024_11_05;
    }

    /**
     * Human-readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::V_2024_11_05 => 'MCP 2024-11-05 (initial)',
            self::V_2025_03_26 => 'MCP 2025-03-26 (Streamable HTTP)',
        };
    }

    /**
     * Try to resolve a version string to an enum case.
     */
    public static function tryResolve(string $version): ?self
    {
        return self::tryFrom($version);
    }

    /**
     * Negotiate the best matching version from a requested version.
     */
    public static function negotiate(string $requested): self
    {
        return self::tryFrom($requested) ?? self::V_2025_03_26;
    }
}
