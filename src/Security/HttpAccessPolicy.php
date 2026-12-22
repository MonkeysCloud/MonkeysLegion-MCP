<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Security;

use InvalidArgumentException;
use MonkeysLegion\Mcp\Support\JsonResponse;

/** Access checks shared by both HTTP entry points. Stdio does not use this policy. */
final readonly class HttpAccessPolicy
{
    private const TOKEN_PATTERN = '[A-Za-z0-9._~+/-]+=*';

    /** @param array<mixed> $allowedOrigins Validated as a list of exact serialized HTTP(S) origins. */
    public function __construct(
        #[\SensitiveParameter] private ?string $bearerToken = null,
        private array $allowedOrigins = [],
    ) {
        if ($bearerToken !== null && !preg_match('#\A' . self::TOKEN_PATTERN . '\z#', $bearerToken)) {
            throw new InvalidArgumentException('MCP HTTP bearer token must be a non-empty bearer token.');
        }

        if (!array_is_list($allowedOrigins)) {
            throw new InvalidArgumentException('MCP HTTP allowed origins must be a list.');
        }
        foreach ($allowedOrigins as $origin) {
            if (!is_string($origin) || !self::isHttpOrigin($origin)) {
                throw new InvalidArgumentException('MCP HTTP allowed origins must be exact HTTP(S) origins.');
            }
        }
    }

    /**
     * Return a denial before any MCP processing. Requests without Origin still require authentication.
     *
     * @param array<array-key, mixed> $headers
     */
    public function rejection(#[\SensitiveParameter] array $headers): ?JsonResponse
    {
        if (($rejection = $this->originRejection($headers)) !== null) {
            return $rejection;
        }

        $credentials = self::headerValues($headers, 'Authorization');
        if ($this->bearerToken === null || count($credentials) !== 1 || !is_string($credentials[0])
            || !preg_match('#\ABearer +(' . self::TOKEN_PATTERN . ')\z#i', trim($credentials[0], " \t"), $matches)
            || !hash_equals($this->bearerToken, $matches[1])) {
            return new JsonResponse('{"error":"Unauthorized"}', 401, [
                'WWW-Authenticate' => 'Bearer',
                'Cache-Control' => 'no-store',
            ]);
        }

        return null;
    }

    /** @param array<array-key, mixed> $headers */
    public function originRejection(array $headers): ?JsonResponse
    {
        $origins = self::headerValues($headers, 'Origin');
        return $origins !== [] && (count($origins) !== 1 || !in_array($origins[0], $this->allowedOrigins, true))
            ? new JsonResponse('{"error":"Origin not allowed"}', 403, ['Cache-Control' => 'no-store']) : null;
    }

    /**
     * @param array<array-key, mixed> $headers
     * @return list<string|null>
     */
    private static function headerValues(#[\SensitiveParameter] array $headers, string $name): array
    {
        $values = [];
        foreach ($headers as $key => $value) {
            if (!is_string($key) || strcasecmp($key, $name) !== 0) {
                continue;
            }

            if (is_array($value) && $value !== []) {
                foreach ($value as $line) {
                    $values[] = is_string($line) ? $line : null;
                }
            } else {
                // A present header with no value is not equivalent to an absent header.
                $values[] = is_string($value) ? $value : null;
            }
        }

        return $values;
    }

    private static function isHttpOrigin(string $origin): bool
    {
        if (!preg_match('~\Ahttps?://(\[[a-fA-F0-9:.]+\]|[a-zA-Z0-9.-]+)(?::([0-9]{1,5}))?\z~', $origin, $parts)) {
            return false;
        }

        $host = $parts[1];
        $validHost = $host[0] === '['
            ? filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
            : filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;

        return $validHost && (!isset($parts[2]) || (int) $parts[2] <= 65535);
    }
}
