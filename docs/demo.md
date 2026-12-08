# Demo

A Keycloak-protected MCP server with five tools, a fake downstream "invoices API" and a
Keycloak realm with users, roles, scopes and organizations. The demo is not part of the
Composer package.

## Start

Requirements: Docker, PHP 8.3+ and Composer.

```bash
git clone https://github.com/nicodeboer/laravel-keycloak-mcp.git
cd laravel-keycloak-mcp
composer install

docker compose up -d     # Keycloak 26.8 on http://localhost:8080, realm "demo"
composer demo:setup      # client scopes, audience mappers, organizations (via the Admin API)
composer serve           # MCP server on http://localhost:8000/mcp/orders
composer demo:check      # optional: keycloak-mcp:check
```

Run `composer demo:setup` once Keycloak has started (about 20 seconds).

| Login | Roles | Organizations |
|---|---|---|
| `alice` / `alice` | admin, user | acme, globex |
| `bob` / `bob` | user | acme |

Keycloak admin console: <http://localhost:8080/admin> (`admin` / `admin`).

## Tools

| Tool | Shows | alice | bob |
|---|---|---|---|
| `list-orders` | base scope `mcp:tools` only | ✓ | ✓ |
| `update-order` | `#[RequiresScope('orders:write')]` → step-up | after step-up | after step-up |
| `admin-report` | `#[RequiresRole('admin')]` → hidden otherwise | ✓ | hidden |
| `my-organization` | `#[RequiresOrganization]` + `X-Organization` | pick acme or globex | acme |
| `invoice-count` | `KeycloakMcp::downstream()` (token exchange) | ✓ | ✓ |

The invoices API (`GET /api/invoices`) only accepts tokens with audience `invoices-api`: the
MCP token itself gets 401 there, the exchanged token is accepted.

## Connect a client

### MCP Inspector (pre-registered client)

```bash
npx @modelcontextprotocol/inspector
```

Transport *Streamable HTTP*, URL `http://localhost:8000/mcp/orders`. Under *Authentication*
use OAuth with client id `mcp-inspector` (public, PKCE; redirect URIs
`http://localhost:6274/*`) and scope `mcp:tools organization:*`. Call `update-order` to see
the step-up challenge.

### Claude Code and other DCR clients

```bash
claude mcp add --transport http orders http://localhost:8000/mcp/orders
```

These clients register themselves (Dynamic Client Registration). Keycloak's default
anonymous-registration policies usually block that: allow `localhost` as a trusted host and
the `mcp:tools`, `orders:write` and `organization` scopes in *Clients → Client registration*,
and see the client quirks in [keycloak.md](keycloak.md). This path is not covered by the
automated demo check.

## What was verified

A scripted MCP client ran this sequence against Keycloak **26.4.7** and **26.8.2**:

1. Unauthenticated call → 401 with `resource_metadata` and `scope="mcp:tools"`.
2. Protected resource metadata → realm as authorization server; RFC 8414 metadata with S256.
3. Login as alice with PKCE → `aud` = server URL + `orders-mcp`.
4. `update-order` → 403 `insufficient_scope`, `scope="mcp:tools orders:write"`; after
   re-authorization the call succeeds.
5. `my-organization` asks to choose with two memberships; `X-Organization: globex` works.
6. `invoice-count` → token exchange → invoices API sees `aud = invoices-api`.
7. bob does not see `admin-report`; calling it returns "Tool not found".

## Troubleshooting

| Symptom | Fix |
|---|---|
| `demo:setup` gets 401 from the Admin API | Keycloak 26.8.2+: the `orders-mcp` client needs the default client scope `kc-admin-api` (the demo realm has it) |
| 401 `Token audience does not include this MCP server` | the token lacks the `mcp:tools` scope (and so the audience mapper): request `mcp:tools` |
| Token exchange fails with `invalid_request` / not in audience | the subject token must contain `orders-mcp` in `aud` (second mapper on `mcp:tools`) |
| URLs show the wrong host | use `http://localhost:8000`; the audience mapper contains that exact URL |
