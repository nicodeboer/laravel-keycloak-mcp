# Keycloak configuration

An MCP client (Claude, VS Code, an agent) gets a token from Keycloak and sends it to your MCP
server. For the server to accept it, the token must:

1. be signed by your realm (issuer = `KEYCLOAK_BASE_URL/realms/<realm>`),
2. contain the **MCP server URL** in `aud` (audience binding, required by the MCP spec),
3. carry the base scope `mcp:tools` (configurable) and any scope a tool asks for.

For `KeycloakMcp::downstream()` (token exchange) the token must also contain the **MCP
server's own client id** in `aud`: Keycloak only lets a client exchange tokens it is an
audience of.

The demo realm and `workbench/app/Console/SetupKeycloakCommand.php` do everything below
through the Admin API; read it as a working reference.

## 1. The MCP server's client

*Clients → Create client*, e.g. `orders-mcp`:

| Setting | Value |
|---|---|
| Client authentication | On |
| Standard flow / Direct access grants | Off (the server never logs users in) |
| Service accounts roles | On, if you use the Admin API |
| Standard Token Exchange (*Capability config*) | On, if you use `KeycloakMcp::downstream()` (Keycloak 26.2+) |

`KEYCLOAK_CLIENT_ID` / `KEYCLOAK_CLIENT_SECRET` in Laravel are this client.

> **Keycloak 26.8.2+ and the Admin API.** The Admin REST API now only accepts tokens issued
> for it. Add the built-in client scope **`kc-admin-api`** as a *Default* client scope of any
> client whose service account calls the Admin API, or every call returns 401.

## 2. Audience: two modes

`KEYCLOAK_MCP_AUDIENCE_MODE` documents which one you use; the server-side check is the same.

### Mode `scope` (default, Keycloak 26.4+)

Keycloak ignores the `resource` parameter MCP clients send, so the audience comes from a
client scope.

1. *Client scopes → Create client scope* `mcp:tools`, type **Optional**, *Include in token
   scope* on.
2. Add two **Audience** mappers to it (*Mappers → By configuration → Audience*):

   | Mapper | Setting | Value |
   |---|---|---|
   | MCP server audience | Included Custom Audience | `https://app.example.com/mcp/orders` |
   | MCP server client audience | Included Client Audience | `orders-mcp` |

   Both with *Add to access token* on.
3. Create scopes for step-up, e.g. `orders:write` (Optional, no mappers needed).
4. Make the scopes available to MCP clients: assign them as *Optional* client scopes to
   pre-registered clients, and as realm *Default optional client scopes*
   (*Client scopes* list → *Assigned type*) so dynamically registered clients get them.

One MCP server per scope with a custom audience: a second server gets its own base scope
(e.g. `billing:mcp`, configured with `KeycloakMcp::web(..., scopes: ['billing:mcp'])`).

### Mode `resource` (experimental)

Start Keycloak with `--features=resource-indicators`. Register the MCP server as a client with
the attribute `resource_url` set to its URL; Keycloak then puts exactly that resource in `aud`
and returns `invalid_target` for unknown resources. See the
[Keycloak MCP guide](https://www.keycloak.org/securing-apps/mcp-authz-server). Keep the
client-audience mapper for token exchange.

## 3. How MCP clients register

| Route | When | Keycloak |
|---|---|---|
| Pre-registration | internal agents, known tools | a public client with PKCE S256 and the client's redirect URIs |
| Client ID Metadata Documents | clients without prior relation (spec: SHOULD) | `--features=cimd` (experimental); client-id URLs must be https, without query string |
| Dynamic Client Registration | fallback | works out of the box; restrict anonymous registration with client registration policies (trusted hosts, allowed scopes) |

Known client quirks (from the Keycloak MCP guide):

- Claude Code and VS Code: turn *Restrict same domain* off for localhost redirects.
- Claude Desktop: turn *Accept Public Client with Confidential-only Grant Types* on.
- ChatGPT: not supported; Keycloak cannot parse its client metadata.
- MCP Inspector: needs anonymous registration policies for allowed scopes, web origins and
  trusted hosts (or use a pre-registered client, as the demo does).

## 4. Organizations

Request `organization` (one organization, chosen at login) or `organization:*` (all
memberships) as an extra scope; the client then selects the active one with the
`X-Organization` header. Membership changes take effect with the next token.

## 5. Check

```bash
php artisan keycloak-mcp:check                   # servers, RFC 8414 metadata, PKCE, DCR, CIMD
php artisan keycloak-mcp:check --token=eyJ...    # does this token's aud/scope fit each server?
```
