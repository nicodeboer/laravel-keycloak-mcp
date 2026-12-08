<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Feature;

use NicoDeBoer\KeycloakMcp\Tests\TestCase;

final class AuthenticationTest extends TestCase
{
    private const METADATA = 'http://localhost/.well-known/oauth-protected-resource/mcp/orders';

    public function test_missing_token_gets_401_with_resource_metadata_and_scope(): void
    {
        $this->fakeKeycloak();

        $this->callMcpTool('mcp/orders', 'list-orders-tool')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="'.self::METADATA.'", scope="mcp:tools"');
    }

    public function test_invalid_token_gets_invalid_token_error(): void
    {
        $this->fakeKeycloak();

        $header = $this->withToken('not.a.jwt')->callMcpTool('mcp/orders', 'list-orders-tool')
            ->assertUnauthorized()
            ->headers->get('WWW-Authenticate');

        $this->assertStringStartsWith('Bearer error="invalid_token"', $header);
        $this->assertStringContainsString('resource_metadata="'.self::METADATA.'"', $header);
    }

    public function test_token_for_another_resource_is_rejected(): void
    {
        $this->actingAsMcpClient(claims: ['aud' => ['https://other.example.com/mcp']])
            ->callMcpTool('mcp/orders', 'list-orders-tool')
            ->assertUnauthorized();
    }

    public function test_azp_alone_is_not_enough(): void
    {
        // A normal app token (azp = this client, aud = account) must not open the MCP server.
        $this->actingAsMcpClient(claims: ['azp' => 'orders-mcp', 'aud' => ['account']])
            ->callMcpTool('mcp/orders', 'list-orders-tool')
            ->assertUnauthorized();
    }

    public function test_trailing_slash_in_audience_is_tolerated(): void
    {
        $this->actingAsMcpClient(claims: ['aud' => [self::RESOURCE.'/']])
            ->callMcpTool('mcp/orders', 'list-orders-tool')
            ->assertOk()
            ->assertJsonPath('result.isError', false);
    }

    public function test_expired_token_is_rejected(): void
    {
        $this->actingAsMcpClient(claims: ['exp' => time() - 3600])
            ->callMcpTool('mcp/orders', 'list-orders-tool')
            ->assertUnauthorized();
    }

    public function test_id_token_is_rejected(): void
    {
        $this->fakeKeycloak();
        $id = $this->keycloakTokens->idToken(['aud' => [self::RESOURCE]]);

        $this->withToken($id)->callMcpTool('mcp/orders', 'list-orders-tool')->assertUnauthorized();
    }

    public function test_missing_base_scope_is_403_insufficient_scope(): void
    {
        $this->fakeKeycloak();
        $token = $this->keycloakToken(['aud' => [self::RESOURCE], 'scope' => 'openid profile']);

        $this->withToken($token)->callMcpTool('mcp/orders', 'list-orders-tool')
            ->assertForbidden()
            ->assertHeader('WWW-Authenticate', 'Bearer error="insufficient_scope", scope="mcp:tools", resource_metadata="'.self::METADATA.'", error_description="Missing scope: mcp:tools"');
    }

    public function test_extra_accepted_audience(): void
    {
        config(['keycloak-mcp.accepted_audiences' => ['https://public.example.com/mcp/orders']]);

        $this->actingAsMcpClient(claims: ['aud' => ['https://public.example.com/mcp/orders']])
            ->callMcpTool('mcp/orders', 'list-orders-tool')
            ->assertOk();
    }

    public function test_user_is_available_in_tools(): void
    {
        $this->actingAsMcpClient(claims: ['sub' => 'user-42'])
            ->callMcpTool('mcp/orders', 'list-orders-tool')
            ->assertOk()
            ->assertJsonPath('result.content.0.text', 'orders for user-42');
    }
}
