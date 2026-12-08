<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dispatched for every tools/call on a protected MCP server, allowed or not.
 * Write it to your audit log. Arguments are null unless
 * keycloak-mcp.audit.log_arguments is enabled.
 */
final class McpToolInvoked
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>|null  $arguments
     */
    public function __construct(
        public readonly string $server,
        public readonly string $tool,
        public readonly ?string $subject,
        public readonly ?Authenticatable $user,
        public readonly ?string $organization,
        public readonly bool $allowed,
        public readonly ?string $reason,
        public readonly float $durationMs,
        public readonly ?array $arguments = null,
    ) {
    }
}
