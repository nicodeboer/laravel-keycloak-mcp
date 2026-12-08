# Architecture & security

## Components

| Component | Role |
|---|---|
| `KeycloakMcp::web()` | Registers the server with `Mcp::web()`, adds `AuthenticateMcpRequest`, removes laravel/mcp's `AddWwwAuthenticateHeader` (it would overwrite our challenges and drop the `scope` hint) |
| `ProtectedResourceMetadataController` | `/.well-known/oauth-protected-resource[/<path>]` (RFC 9728) |
| `AuthenticateMcpRequest` | Token validation, audience binding, base scopes, per-call checks, user login, audit |
| `PrimitiveRegistry` | Maps a tool/prompt name to its class (from the server's `$tools` / `$prompts`) so requirements are checked before dispatch |
| `Requirements` + attributes | `#[RequiresScope]`, `#[RequiresRole]`, `#[RequiresOrganization]` |
| `AuthorizesWithKeycloak` | `shouldRegister()`: hides primitives the user may not use (laravel/mcp then also refuses to call them) |
| `KeycloakMcp::downstream()` | Token exchange + cache for calls to other APIs |
| laravel-keycloak | JWKS cache, token decoding, user provisioning, organizations, OIDC client |

## Request flow

```mermaid
sequenceDiagram
    autonumber
    participant C as MCP client
    participant M as AuthenticateMcpRequest
    participant T as laravel/mcp + tool
    participant K as Keycloak

    C->>M: POST /mcp/orders (no token)
    M-->>C: 401 WWW-Authenticate: resource_metadata, scope="mcp:tools"
    C->>M: GET /.well-known/oauth-protected-resource/mcp/orders
    M-->>C: resource, authorization_servers=[realm]
    C->>K: authorize (PKCE, scope mcp:tools) → token
    C->>M: tools/call update-order (Bearer)
    M->>M: signature · iss · exp · typ · aud ∋ server URL · base scopes
    M-->>C: 403 insufficient_scope, scope="mcp:tools orders:write"
    C->>K: re-authorize with orders:write → new token
    C->>M: tools/call update-order (new token)
    M->>T: dispatch (user on guard, token on KeycloakManager)
    T->>K: token exchange for invoices-api (downstream)
    T-->>C: result
```

## Decisions

- **Own audience check instead of laravel-keycloak's.** A web app accepts `azp = client_id`;
  an MCP server must not (a token for the web app could otherwise be replayed against the MCP
  server). `aud` must contain the server URL or a configured alias.
- **Scopes before dispatch, roles via hiding.** A missing scope can be fixed by the client
  (step-up), so it is an HTTP 403 with a challenge and the tool stays listed. A missing role
  cannot, so the tool is hidden and a direct call is answered exactly like an unknown tool,
  revealing nothing.
- **Organization errors are tool results.** The model can read them and ask the user, or
  retry with `X-Organization`.
- **Step-up scope set** = base scopes + the token's scopes this server knows + the missing
  ones (the spec's "recommended approach"), so a client does not lose earlier grants.
- **Downstream tokens per session.** Cached by subject, Keycloak session, audience and scopes
  until 30 s before expiry; the inbound token is not exposed by any package API.

## Security checklist

| Threat | Mitigation |
|---|---|
| Token for another app or resource | strict `aud` check; tests cover `azp`-only tokens |
| Token passthrough / confused deputy | token exchange only; downstream APIs can require their own audience (demo: invoices API rejects the MCP token with 401) |
| Over-broad first consent | `scopes_supported` minimal; extra scopes only by step-up |
| Hidden ≠ authorized | role checks run in the middleware as well, not only via `shouldRegister` |
| Tenant spoofing via header | organization must be in the signed token |
| Destructive tools triggered by prompt injection | separate write scopes + `#[IsDestructive]`; clients can ask the user to confirm |
| Sensitive data in logs | audit events omit arguments unless enabled; tokens are never logged |

## Limitations

- Primitives added at runtime in `Server::boot()` are not in the registry: their scopes are
  not checked before dispatch. Use static `$tools` / `$prompts`, or check in the tool.
- Resources are protected by roles/organizations (`AuthorizesWithKeycloak`), not by
  pre-dispatch scope checks.
- One audience mapper per server URL in mode `scope`.
