<?php

declare(strict_types=1);

namespace MonkeysLegion\Mcp\Security;

use Mcp\Server\Transport\Http\OAuth\AuthorizationTokenValidatorInterface;
use Mcp\Server\Transport\Http\OAuth\ProtectedResourceMetadata;

/** OAuth resource configuration. The validator must verify tokens for metadata's canonical audience. */
final readonly class SdkOAuthResource
{
    public function __construct(
        public ProtectedResourceMetadata $metadata,
        public AuthorizationTokenValidatorInterface $validator,
    ) {}
}
