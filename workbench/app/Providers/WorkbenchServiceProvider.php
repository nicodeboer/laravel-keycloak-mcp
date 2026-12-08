<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use NicoDeBoer\KeycloakMcp\Facades\KeycloakMcp;
use Workbench\App\Console\SetupKeycloakCommand;
use Workbench\App\Mcp\OrdersServer;

/**
 * Demo: an MCP server protected by Keycloak, plus a fake downstream
 * "invoices API" that only accepts tokens issued for audience invoices-api.
 */
class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The downstream API's guard: only tokens with aud=invoices-api.
        $this->app['config']->set('auth.guards.invoices', ['driver' => 'keycloak']);
        $this->app['config']->set('keycloak.token.audience', ['invoices-api']);
    }

    public function boot(): void
    {
        KeycloakMcp::web('/mcp/orders', OrdersServer::class);

        Route::get('/', fn () => response()->json([
            'mcp_server' => url('/mcp/orders'),
            'metadata' => url('/.well-known/oauth-protected-resource/mcp/orders'),
            'docs' => 'docs/demo.md',
        ]));

        Route::middleware('auth:invoices')->get('/api/invoices', fn () => [
            'count' => 3,
            'for' => auth('invoices')->user()?->getAuthIdentifier(),
            'token_audience' => \NicoDeBoer\Keycloak\Facades\Keycloak::token()?->audience(),
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands([SetupKeycloakCommand::class]);
        }
    }
}
