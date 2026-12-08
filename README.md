# Laravel Keycloak MCP

[![Tests](https://github.com/nicodeboer/laravel-keycloak-mcp/actions/workflows/tests.yml/badge.svg)](https://github.com/nicodeboer/laravel-keycloak-mcp/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/nicodeboer/laravel-keycloak-mcp.svg)](https://packagist.org/packages/nicodeboer/laravel-keycloak-mcp)
[![Total Downloads](https://img.shields.io/packagist/dt/nicodeboer/laravel-keycloak-mcp.svg)](https://packagist.org/packages/nicodeboer/laravel-keycloak-mcp)
![PHP](https://img.shields.io/badge/php-8.3%2B-777bb4)
![Laravel](https://img.shields.io/badge/laravel-12%20%7C%2013-ff2d20)
![Keycloak](https://img.shields.io/badge/keycloak-26.4%2B-4d4d4d)
![License](https://img.shields.io/badge/license-MIT-green)

Secure your [Laravel MCP](https://github.com/laravel/mcp) servers with **Keycloak**, the way
the MCP specification expects: Claude, VS Code and your own agents sign in through Keycloak
with OAuth 2.1 + PKCE, every request is bound to your server, and each tool is guarded by
Keycloak scopes, roles and organizations.

```php
// routes/ai.php
KeycloakMcp::web('/mcp/orders', OrdersServer::class);
```

```php
#[Description('Changes the status of an order.')]
#[RequiresScope('orders:write')]          // missing? → 403 insufficient_scope → client steps up
#[RequiresRole('sales', 'orders-api:manager')]  // missing? → tool hidden and not callable
#[RequiresOrganization]                   // active Keycloak organization required
class UpdateOrderTool extends Tool
{
    use AuthorizesWithKeycloak;

    public function handle(Request $request): Response
    {
        // Call another API as this user – via token exchange, never by forwarding the token
        KeycloakMcp::downstream('invoices-api')->post('https://invoices.internal/api/...');

        return Response::text('Done.');
    }
}
```

Built on [`nicodeboer/laravel-keycloak`](https://github.com/nicodeboer/laravel-keycloak).
No Laravel Passport, no second authorization server.

## What it does

| MCP spec (2025-11-25) requirement | How |
|---|---|
| Protected Resource Metadata (RFC 9728) | `/.well-known/oauth-protected-resource/<path>` per server, pointing at your Keycloak realm |
| `WWW-Authenticate` with `resource_metadata` and `scope` on 401 | Automatic, replacing laravel/mcp's Passport-oriented header |
| Tokens must be issued for **this** server (audience binding) | `aud` must contain the server URL; `azp` alone is rejected |
| `insufficient_scope` + step-up | Per tool with `#[RequiresScope]`, checked **before** the tool runs |
| No token passthrough | `KeycloakMcp::downstream()` exchanges the token (RFC 8693) and caches it per session |
| — | Roles and Keycloak Organizations per tool, audit event per call, `keycloak-mcp:check` |

Verified end-to-end against **Keycloak 26.4 and 26.8**: discovery, login with PKCE,
step-up, organization selection, token exchange to a downstream API, and role-based hiding.

## Requirements

- PHP 8.3+, Laravel 12 or 13, `laravel/mcp` ^1.3
- Keycloak 26.4+ (audience mode `scope`); resource indicators need a newer Keycloak with
  `--features=resource-indicators` (experimental)

## Installation

```bash
composer require nicodeboer/laravel-keycloak-mcp
php artisan vendor:publish --tag=keycloak-config        # laravel-keycloak, if not done yet
php artisan vendor:publish --tag=keycloak-mcp-config    # optional
```

```dotenv
KEYCLOAK_BASE_URL=https://auth.example.com
KEYCLOAK_REALM=my-realm
KEYCLOAK_CLIENT_ID=orders-mcp        # the MCP server's own (confidential) client
KEYCLOAK_CLIENT_SECRET=...
```

```php
// routes/ai.php  — use KeycloakMcp::web() instead of Mcp::web()
use NicoDeBoer\KeycloakMcp\Facades\KeycloakMcp;

KeycloakMcp::web('/mcp/orders', OrdersServer::class);
```

Do **not** call `Mcp::oauthRoutes()`: that registers Passport metadata.

Then configure Keycloak (client scope `mcp:tools` with two audience mappers) as described in
[docs/keycloak.md](docs/keycloak.md) and run:

```bash
php artisan keycloak-mcp:check
php artisan keycloak-mcp:check --token=eyJ...   # does this token work for my servers?
```

## Writing tools

| Attribute | When missing | Notes |
|---|---|---|
| `#[RequiresScope('a', 'b')]` | HTTP 403 `insufficient_scope` with the scopes to request | all required; the tool stays listed so clients can step up |
| `#[RequiresRole('admin', 'client:role')]` | tool hidden from `tools/list`, call answered as "not found" | one of the roles; repeat the attribute for AND |
| `#[RequiresOrganization]` / `#[RequiresOrganization('acme')]` | tool error asking to pick an organization | select with the `X-Organization` header, or the user's only membership |

Use the `AuthorizesWithKeycloak` trait so role and organization rules also hide the tool.
The same attributes work on prompts.

Inside a tool everything from laravel-keycloak is available:

```php
$request->user();                    // local user (or KeycloakUser in stateless mode)
Keycloak::token()->hasRole('admin');
Keycloak::organization()?->alias;
KeycloakMcp::downstream('invoices-api', ['invoices:read'])->get($url);
```

### Audit

Every `tools/call` dispatches `NicoDeBoer\KeycloakMcp\Events\McpToolInvoked` (server, tool,
subject, user, organization, allowed, reason, duration; arguments only when
`keycloak-mcp.audit.log_arguments` is on).

```php
Event::listen(McpToolInvoked::class, fn ($e) => AuditLog::create([...]));
```

## Testing your server

```php
use NicoDeBoer\KeycloakMcp\Testing\InteractsWithKeycloakMcp;

$this->actingAsMcpClient(scopes: ['orders:write'], claims: ['realm_access' => ['roles' => ['sales']]])
     ->callMcpTool('mcp/orders', 'update-order', ['id' => 1001, 'status' => 'shipped'])
     ->assertJsonPath('result.isError', false);
```

Tokens are real RS256 JWTs; Keycloak's JWKS endpoint is faked.

## Demo

```bash
docker compose up -d && composer install && composer demo:setup && composer serve
```

An MCP server on `http://localhost:8000/mcp/orders` with five tools, each showing one kind of
authorization. See [docs/demo.md](docs/demo.md) for connecting MCP Inspector or Claude Code.

## Documentation

- [Keycloak configuration](docs/keycloak.md) — audience modes, client registration, client quirks
- [Architecture & security](docs/architecture.md)
- [Demo](docs/demo.md)

## License

MIT © Nico de Boer
