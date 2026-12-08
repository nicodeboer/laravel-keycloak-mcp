<?php

declare(strict_types=1);

namespace Workbench\App\Console;

use Illuminate\Console\Command;
use NicoDeBoer\Keycloak\Admin\AdminClient;
use NicoDeBoer\Keycloak\Exceptions\AdminApiException;
use NicoDeBoer\Keycloak\Facades\Keycloak;

/**
 * Configures the demo realm for MCP through the Admin API ("scope" audience
 * mode): client scopes mcp:tools and orders:write, the audience mappers that
 * put the MCP server URL and the orders-mcp client in "aud", the scopes on
 * the MCP clients, and two organizations. Safe to run repeatedly.
 */
class SetupKeycloakCommand extends Command
{
    protected $signature = 'demo:setup-keycloak';

    protected $description = 'Configure the demo realm for the MCP server';

    public function handle(): int
    {
        $admin = Keycloak::admin();
        $resource = url('/mcp/orders');

        $mcpTools = $this->scope($admin, 'mcp:tools', 'Use the Orders MCP server');
        $this->mapper($admin, $mcpTools, 'MCP server audience', ['included.custom.audience' => $resource]);
        // Needed for token exchange: the exchanging client must be in the subject token's audience.
        $this->mapper($admin, $mcpTools, 'MCP server client audience', ['included.client.audience' => 'orders-mcp']);
        $ordersWrite = $this->scope($admin, 'orders:write', 'Change orders');

        $organization = collect($admin->get('/client-scopes') ?? [])->firstWhere('name', 'organization')['id'] ?? null;

        foreach (['mcp-inspector'] as $clientId) {
            $uuid = $admin->clientUuid($clientId);

            foreach (array_filter([$mcpTools, $ordersWrite, $organization]) as $scopeId) {
                $admin->put("/clients/{$uuid}/optional-client-scopes/{$scopeId}");
            }
        }

        // Dynamically registered clients (Claude Code, VS Code) get the realm's default optional scopes.
        $admin->put("/default-optional-client-scopes/{$mcpTools}");
        $admin->put("/default-optional-client-scopes/{$ordersWrite}");

        foreach (['acme' => ['Acme Corp', ['alice', 'bob']], 'globex' => ['Globex', ['alice']]] as $alias => [$name, $members]) {
            $id = $admin->organizationByAlias($alias)['id'] ?? $admin->createOrganization($name, $alias, ["{$alias}.test"]);

            foreach ($members as $username) {
                try {
                    $admin->addOrganizationMember($id, $admin->userByUsername($username)['id']);
                } catch (AdminApiException $e) {
                    if ($e->status !== 409) {
                        throw $e;
                    }
                }
            }
        }

        $this->components->info("Realm configured. MCP server: {$resource}");
        $this->components->twoColumnDetail('Client scopes', 'mcp:tools (aud: server URL + orders-mcp), orders:write');
        $this->components->twoColumnDetail('Organizations', 'acme (alice, bob), globex (alice)');

        return self::SUCCESS;
    }

    private function scope(AdminClient $admin, string $name, string $consent): string
    {
        $existing = collect($admin->get('/client-scopes') ?? [])->firstWhere('name', $name);

        if ($existing !== null) {
            return $existing['id'];
        }

        $response = $admin->post('/client-scopes', [
            'name' => $name,
            'protocol' => 'openid-connect',
            'attributes' => [
                'include.in.token.scope' => 'true',
                'display.on.consent.screen' => 'true',
                'consent.screen.text' => $consent,
            ],
        ]);

        return basename((string) parse_url($response->header('Location'), PHP_URL_PATH));
    }

    /**
     * @param  array<string, string>  $config
     */
    private function mapper(AdminClient $admin, string $scopeId, string $name, array $config): void
    {
        $existing = collect($admin->get("/client-scopes/{$scopeId}/protocol-mappers/models") ?? [])->firstWhere('name', $name);

        $mapper = [
            'name' => $name,
            'protocol' => 'openid-connect',
            'protocolMapper' => 'oidc-audience-mapper',
            'config' => [...$config, 'access.token.claim' => 'true', 'id.token.claim' => 'false', 'introspection.token.claim' => 'true'],
        ];

        $existing === null
            ? $admin->post("/client-scopes/{$scopeId}/protocol-mappers/models", $mapper)
            : $admin->put("/client-scopes/{$scopeId}/protocol-mappers/models/{$existing['id']}", ['id' => $existing['id'], ...$mapper]);
    }
}
