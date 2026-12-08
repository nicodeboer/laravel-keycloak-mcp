<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests;

use Laravel\Mcp\Server\McpServiceProvider;
use NicoDeBoer\Keycloak\KeycloakServiceProvider;
use NicoDeBoer\KeycloakMcp\Facades\KeycloakMcp;
use NicoDeBoer\KeycloakMcp\KeycloakMcpServiceProvider;
use NicoDeBoer\KeycloakMcp\Testing\InteractsWithKeycloakMcp;
use NicoDeBoer\KeycloakMcp\Tests\Fixtures\OrdersServer;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use InteractsWithKeycloakMcp;

    public const ISSUER = 'https://kc.test/realms/demo';

    public const RESOURCE = 'http://localhost/mcp/orders';

    protected function getPackageProviders($app): array
    {
        return [McpServiceProvider::class, KeycloakServiceProvider::class, KeycloakMcpServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.url', 'http://localhost');
        $app['config']->set('keycloak.base_url', 'https://kc.test');
        $app['config']->set('keycloak.realm', 'demo');
        $app['config']->set('keycloak.client_id', 'orders-mcp');
        $app['config']->set('keycloak.client_secret', 'secret');
        $app['config']->set('keycloak.users.mode', 'stateless');
        $app['config']->set('cache.default', 'array');
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Independent of the demo's APP_URL in testbench.yaml.
        \Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
    }

    protected function defineRoutes($router): void
    {
        KeycloakMcp::web('/mcp/orders', OrdersServer::class);
    }
}
