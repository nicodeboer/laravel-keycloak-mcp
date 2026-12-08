<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Testing;

use Illuminate\Testing\TestResponse;
use NicoDeBoer\Keycloak\Testing\InteractsWithKeycloak;
use NicoDeBoer\KeycloakMcp\KeycloakMcp;

/**
 * Feature-test helpers for Keycloak-protected MCP servers:
 *
 *   $this->actingAsMcpClient(scopes: ['orders:write'])
 *        ->callMcpTool('mcp/orders', 'update-order', ['id' => 1])
 *        ->assertOk();
 */
trait InteractsWithKeycloakMcp
{
    use InteractsWithKeycloak;

    /**
     * Bearer token as an MCP client would get it: aud = the server's resource
     * URL (and the app's client id, needed for token exchange).
     *
     * @param  list<string>  $scopes  in addition to the server's base scopes
     * @param  array<string, mixed>  $claims
     */
    protected function actingAsMcpClient(array $scopes = [], array $claims = [], ?string $server = null): static
    {
        $mcp = app(KeycloakMcp::class);
        $protected = $server !== null ? $mcp->server($server) : (array_values($mcp->servers())[0] ?? null);

        $base = $protected !== null ? $mcp->baseScopes($protected) : (config('keycloak-mcp.scopes') ?? []);
        $audience = array_values(array_filter([$protected?->resourceUrl(), config('keycloak.client_id')]));

        return $this->withToken($this->keycloakToken([
            'azp' => 'mcp-client',
            'aud' => $audience,
            'scope' => implode(' ', array_unique(['openid', ...$base, ...$scopes])),
            ...$claims,
        ]));
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function callMcpTool(string $uri, string $tool, array $arguments = [], array $headers = []): TestResponse
    {
        return $this->mcpRequest($uri, 'tools/call', ['name' => $tool, 'arguments' => (object) $arguments], $headers);
    }

    protected function listMcpTools(string $uri, array $headers = []): TestResponse
    {
        return $this->mcpRequest($uri, 'tools/list', [], $headers);
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, string>  $headers
     */
    protected function mcpRequest(string $uri, string $method, array $params = [], array $headers = []): TestResponse
    {
        return $this->postJson('/'.ltrim($uri, '/'), [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
            'params' => (object) $params,
        ], ['Accept' => 'application/json, text/event-stream', ...$headers]);
    }
}
