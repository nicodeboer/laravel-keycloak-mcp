<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Feature;

use NicoDeBoer\KeycloakMcp\Tests\TestCase;

final class MetadataTest extends TestCase
{
    public function test_path_specific_metadata(): void
    {
        config(['keycloak-mcp.metadata.resource_name' => 'Orders', 'keycloak-mcp.metadata.resource_documentation' => 'https://docs.example.com/mcp']);

        $this->getJson('/.well-known/oauth-protected-resource/mcp/orders')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertExactJson([
                'resource' => self::RESOURCE,
                'authorization_servers' => [self::ISSUER],
                'scopes_supported' => ['mcp:tools'],
                'bearer_methods_supported' => ['header'],
                'resource_name' => 'Orders',
                'resource_documentation' => 'https://docs.example.com/mcp',
            ]);
    }

    public function test_root_metadata_describes_first_server(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource')->assertOk()->assertJsonPath('resource', self::RESOURCE);
    }

    public function test_unknown_path_is_404(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource/mcp/unknown')->assertNotFound();
    }

    public function test_resource_override_and_server_scopes(): void
    {
        \NicoDeBoer\KeycloakMcp\Facades\KeycloakMcp::web('/mcp/billing', \NicoDeBoer\KeycloakMcp\Tests\Fixtures\OrdersServer::class, resource: 'https://mcp.example.com/billing/', scopes: ['billing:use']);

        $this->getJson('/.well-known/oauth-protected-resource/mcp/billing')
            ->assertJsonPath('resource', 'https://mcp.example.com/billing')
            ->assertJsonPath('scopes_supported', ['mcp:tools', 'billing:use']);
    }
}
