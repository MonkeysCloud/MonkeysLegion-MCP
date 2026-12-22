<?php

declare(strict_types=1);

namespace MonkeysLegion\Mcp\Transport;

use Mcp\Server\Session\SessionLockInterface;
use Mcp\Server\Session\SessionStoreInterface;

/** Shared session state and the matching lock for older Streamable HTTP clients. */
final readonly class SdkHttpSessions
{
    public function __construct(public SessionStoreInterface $store, public SessionLockInterface $lock) {}
}
