<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Feature;

use Illuminate\Support\Facades\Event;
use NicoDeBoer\KeycloakMcp\Events\McpToolInvoked;
use NicoDeBoer\KeycloakMcp\Tests\TestCase;

final class AuthorizationTest extends TestCase
{
    private function toolNames(array $scopes = [], array $claims = []): array
    {
        return array_column($this->actingAsMcpClient($scopes, $claims)->listMcpTools('mcp/orders')->assertOk()->json('result.tools'), 'name');
    }

    public function test_tool_without_scope_gets_step_up_challenge(): void
    {
        $response = $this->actingAsMcpClient(['profile'])->callMcpTool('mcp/orders', 'update-order-tool')->assertForbidden();

        $this->assertSame(
            'Bearer error="insufficient_scope", scope="mcp:tools orders:write", resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp/orders", error_description="[update-order-tool] requires scope: orders:write"',
            $response->headers->get('WWW-Authenticate'),
        );
    }

    public function test_step_up_scope_set_keeps_previously_granted_known_scopes(): void
    {
        // A token that already holds a scope another tool declares keeps it on step-up.
        $this->app['config']->set('keycloak-mcp.scopes', ['mcp:tools']);

        $header = $this->actingAsMcpClient(['invoices:read', 'orders:read'])
            ->callMcpTool('mcp/orders', 'update-order-tool')
            ->headers->get('WWW-Authenticate');

        $this->assertStringContainsString('scope="mcp:tools orders:write"', $header);
        $this->assertStringNotContainsString('openid', $header);
    }

    public function test_tool_with_scope_runs(): void
    {
        $this->actingAsMcpClient(['orders:write'])
            ->callMcpTool('mcp/orders', 'update-order-tool')
            ->assertOk()
            ->assertJsonPath('result.content.0.text', 'updated');
    }

    public function test_scoped_tools_stay_listed_so_clients_can_step_up(): void
    {
        $this->assertContains('update-order-tool', $this->toolNames());
    }

    public function test_role_tool_hidden_without_role(): void
    {
        $this->assertNotContains('admin-tool', $this->toolNames());
    }

    public function test_role_tool_listed_with_realm_or_client_role(): void
    {
        $this->assertContains('admin-tool', $this->toolNames(claims: ['realm_access' => ['roles' => ['admin']]]));
        $this->assertContains('admin-tool', $this->toolNames(claims: ['resource_access' => ['orders-api' => ['roles' => ['manager']]]]));
    }

    public function test_calling_role_tool_without_role_looks_like_unknown_tool(): void
    {
        $this->actingAsMcpClient()
            ->callMcpTool('mcp/orders', 'admin-tool')
            ->assertOk()
            ->assertJsonPath('error.message', 'Tool [admin-tool] not found.');
    }

    public function test_calling_role_tool_with_role(): void
    {
        $this->actingAsMcpClient(claims: ['realm_access' => ['roles' => ['admin']]])
            ->callMcpTool('mcp/orders', 'admin-tool')
            ->assertJsonPath('result.content.0.text', 'admin ok');
    }

    public function test_organization_tool_hidden_without_memberships(): void
    {
        $this->assertNotContains('organization-tool', $this->toolNames());
        $this->assertContains('organization-tool', $this->toolNames(claims: ['organization' => ['acme']]));
    }

    public function test_organization_tool_uses_single_membership(): void
    {
        $this->actingAsMcpClient(claims: ['organization' => ['acme']])
            ->callMcpTool('mcp/orders', 'organization-tool')
            ->assertJsonPath('result.content.0.text', 'organization acme');
    }

    public function test_organization_tool_needs_selection_when_ambiguous(): void
    {
        $this->actingAsMcpClient(claims: ['organization' => ['acme', 'globex']])
            ->callMcpTool('mcp/orders', 'organization-tool')
            ->assertJsonPath('result.isError', true)
            ->assertJsonPath('result.content.0.text', 'Select an organization with the X-Organization header. Your organizations: acme, globex.');
    }

    public function test_organization_selected_by_header(): void
    {
        $this->actingAsMcpClient(claims: ['organization' => ['acme', 'globex']])
            ->callMcpTool('mcp/orders', 'organization-tool', headers: ['X-Organization' => 'globex'])
            ->assertJsonPath('result.content.0.text', 'organization globex');
    }

    public function test_foreign_organization_header_is_refused(): void
    {
        $this->actingAsMcpClient(claims: ['organization' => ['acme', 'globex']])
            ->callMcpTool('mcp/orders', 'organization-tool', headers: ['X-Organization' => 'initech'])
            ->assertJsonPath('result.isError', true);
    }

    public function test_audit_event_for_allowed_and_denied_calls(): void
    {
        Event::fake([McpToolInvoked::class]);

        $this->actingAsMcpClient(claims: ['sub' => 'u1'])->callMcpTool('mcp/orders', 'list-orders-tool', ['secret' => 'x']);
        $this->actingAsMcpClient(claims: ['sub' => 'u1'])->callMcpTool('mcp/orders', 'update-order-tool');

        Event::assertDispatched(McpToolInvoked::class, fn (McpToolInvoked $e) => $e->tool === 'list-orders-tool' && $e->allowed && $e->subject === 'u1' && $e->arguments === null);
        Event::assertDispatched(McpToolInvoked::class, fn (McpToolInvoked $e) => $e->tool === 'update-order-tool' && ! $e->allowed && $e->reason === 'insufficient_scope');
    }

    public function test_audit_can_include_arguments(): void
    {
        Event::fake([McpToolInvoked::class]);
        config(['keycloak-mcp.audit.log_arguments' => true]);

        $this->actingAsMcpClient()->callMcpTool('mcp/orders', 'list-orders-tool', ['q' => 'open']);

        Event::assertDispatched(McpToolInvoked::class, fn (McpToolInvoked $e) => $e->arguments === ['q' => 'open']);
    }
}
