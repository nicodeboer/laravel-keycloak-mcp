<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Support;

/**
 * An MCP server route protected by Keycloak.
 */
final readonly class ProtectedServer
{
    /**
     * @param  string  $uri  route URI without leading slash, e.g. "mcp/orders"
     * @param  class-string  $serverClass
     * @param  ?string  $resource  canonical resource URL; null = absolute URL of the route
     * @param  list<string>  $scopes  extra scopes every request to this server needs
     */
    public function __construct(
        public string $uri,
        public string $serverClass,
        public ?string $resource = null,
        public array $scopes = [],
    ) {
    }

    /** Canonical resource identifier (RFC 8707): no trailing slash, no fragment. */
    public function resourceUrl(): string
    {
        return rtrim($this->resource ?? url($this->uri), '/');
    }

    public function metadataUrl(): string
    {
        return url('.well-known/oauth-protected-resource/'.$this->uri);
    }
}
