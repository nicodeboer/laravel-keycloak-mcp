# Changelog

## [Unreleased]

### Added
- `KeycloakMcp::web()`: Keycloak-protected MCP servers on top of laravel/mcp
- RFC 9728 protected resource metadata per server
- 401/403 bearer challenges with `resource_metadata` and `scope`; `insufficient_scope` step-up
- Audience binding on the MCP server URL
- `#[RequiresScope]`, `#[RequiresRole]`, `#[RequiresOrganization]` for tools and prompts; `AuthorizesWithKeycloak`
- `KeycloakMcp::downstream()`: token exchange with per-session cache
- `McpToolInvoked` audit event, `keycloak-mcp:check`, testing helpers
- Demo with Keycloak realm; verified end-to-end on Keycloak 26.4.7 and 26.8.2
