<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use NicoDeBoer\Keycloak\Exceptions\KeycloakException;
use NicoDeBoer\Keycloak\KeycloakManager;
use NicoDeBoer\Keycloak\Support\HttpClient;
use NicoDeBoer\Keycloak\Support\Realm;
use NicoDeBoer\KeycloakMcp\Http\Middleware\AuthenticateMcpRequest;
use NicoDeBoer\KeycloakMcp\Support\ProtectedServer;

/**
 * Registry of Keycloak-protected MCP servers and entry point behind the
 * KeycloakMcp facade.
 */
class KeycloakMcp
{
    /** @var array<string, ProtectedServer> keyed by route URI */
    private array $servers = [];

    public function __construct(
        private readonly Realm $realm,
        private readonly KeycloakManager $keycloak,
        private readonly HttpClient $http,
        private readonly Cache $cache,
    ) {
    }

    /**
     * Register an MCP server (Mcp::web) protected by Keycloak.
     *
     * @param  class-string  $serverClass
     * @param  ?string  $resource  canonical resource URL if it differs from the route's absolute URL
     * @param  list<string>  $scopes  extra scopes every request to this server needs
     */
    public function web(string $uri, string $serverClass, ?string $resource = null, array $scopes = []): Route
    {
        $route = Mcp::web($uri, $serverClass)
            ->middleware(AuthenticateMcpRequest::class)
            ->withoutMiddleware(AddWwwAuthenticateHeader::class);

        $this->servers[$route->uri()] = new ProtectedServer($route->uri(), $serverClass, $resource, array_values($scopes));

        return $route;
    }

    /**
     * @return array<string, ProtectedServer>
     */
    public function servers(): array
    {
        return $this->servers;
    }

    public function server(string $uri): ?ProtectedServer
    {
        return $this->servers[trim($uri, '/')] ?? null;
    }

    public function serverFor(Request $request): ?ProtectedServer
    {
        $route = $request->route();

        return $route instanceof Route ? $this->server($route->uri()) : null;
    }

    /**
     * Scopes every request to the server needs (global + per server).
     *
     * @return list<string>
     */
    public function baseScopes(ProtectedServer $server): array
    {
        return array_values(array_unique([...(config('keycloak-mcp.scopes') ?? []), ...$server->scopes]));
    }

    /**
     * RFC 9728 Protected Resource Metadata for a server.
     *
     * @return array<string, mixed>
     */
    public function metadata(ProtectedServer $server): array
    {
        return array_filter([
            'resource' => $server->resourceUrl(),
            'authorization_servers' => [$this->realm->issuer()],
            'scopes_supported' => $this->baseScopes($server),
            'bearer_methods_supported' => ['header'],
            'resource_name' => config('keycloak-mcp.metadata.resource_name'),
            'resource_documentation' => config('keycloak-mcp.metadata.resource_documentation'),
        ], static fn ($value) => $value !== null && $value !== '');
    }

    /**
     * HTTP request to a downstream API on behalf of the MCP user.
     *
     * The inbound token is never forwarded: it is exchanged (RFC 8693) for a
     * token aimed at $audience, cached per Keycloak session until shortly
     * before it expires.
     *
     * @param  list<string>  $scopes
     */
    public function downstream(string $audience, array $scopes = []): PendingRequest
    {
        return $this->http->request()->withToken($this->downstreamToken($audience, $scopes));
    }

    /**
     * @param  list<string>  $scopes
     */
    public function downstreamToken(string $audience, array $scopes = []): string
    {
        $token = $this->keycloak->token() ?? throw new KeycloakException('No authenticated MCP request: nothing to exchange.');

        sort($scopes);
        $key = 'keycloak-mcp:downstream:'.sha1(implode('|', [$token->subject(), $token->sessionId() ?? $token->raw, $audience, implode(' ', $scopes)]));

        if (is_string($cached = $this->cache->get($key))) {
            return $cached;
        }

        $tokens = $this->keycloak->client()->exchangeToken($token->raw, $audience, $scopes);
        $ttl = ($tokens->expiresAt ?? time() + 60) - time() - (int) config('keycloak-mcp.downstream.cache_margin', 30);

        if ($ttl > 0) {
            $this->cache->put($key, $tokens->accessToken, $ttl);
        }

        return $tokens->accessToken;
    }
}
