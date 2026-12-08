<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use NicoDeBoer\Keycloak\KeycloakManager;
use NicoDeBoer\Keycloak\Support\HttpClient;
use NicoDeBoer\Keycloak\Support\Realm;
use NicoDeBoer\KeycloakMcp\Console\CheckCommand;
use NicoDeBoer\KeycloakMcp\Http\Controllers\ProtectedResourceMetadataController;
use NicoDeBoer\KeycloakMcp\Support\PrimitiveRegistry;

final class KeycloakMcpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/keycloak-mcp.php', 'keycloak-mcp');

        $this->app->singleton(KeycloakMcp::class, fn (Application $app) => new KeycloakMcp(
            $app->make(Realm::class),
            $app->make(KeycloakManager::class),
            $app->make(HttpClient::class),
            $app['cache']->store($app['config']['keycloak.jwks.cache_store']),
        ));

        $this->app->scoped(PrimitiveRegistry::class);
    }

    public function boot(): void
    {
        $guard = (string) $this->app['config']['keycloak-mcp.guard'];

        if ($this->app['config']["auth.guards.{$guard}"] === null) {
            $this->app['config']->set("auth.guards.{$guard}", ['driver' => 'keycloak']);
        }

        if ($this->app['config']['keycloak-mcp.metadata.routes']) {
            Route::get('.well-known/oauth-protected-resource/{path?}', ProtectedResourceMetadataController::class)
                ->where('path', '.*')
                ->name('keycloak-mcp.metadata');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/keycloak-mcp.php' => config_path('keycloak-mcp.php')], 'keycloak-mcp-config');
            $this->commands([CheckCommand::class]);
        }
    }
}
