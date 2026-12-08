<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Scopes every MCP request needs
    |--------------------------------------------------------------------------
    |
    | Advertised as scopes_supported in the protected resource metadata and
    | required on every request to a protected MCP server. Keep this minimal:
    | tools ask for more scopes through step-up (#[RequiresScope]).
    |
    */

    'scopes' => ['mcp:tools'],

    /*
    |--------------------------------------------------------------------------
    | Audience mode
    |--------------------------------------------------------------------------
    |
    | How Keycloak puts the MCP server URL in the token's "aud" claim:
    |   "scope"    – client scopes with an Audience mapper (works on 26.4+)
    |   "resource" – RFC 8707 resource indicators (Keycloak started with
    |                --features=resource-indicators, experimental)
    | The server-side check is identical; the mode drives keycloak-mcp:check
    | and the documentation shown by it.
    |
    */

    'audience_mode' => env('KEYCLOAK_MCP_AUDIENCE_MODE', 'scope'),

    /*
    |--------------------------------------------------------------------------
    | Extra accepted audiences
    |--------------------------------------------------------------------------
    |
    | Tokens are accepted when "aud" contains the server's resource URL or one
    | of these values (e.g. when a proxy changes the public URL). The azp
    | claim alone is never enough for an MCP server.
    |
    */

    'accepted_audiences' => array_filter(explode(',', (string) env('KEYCLOAK_MCP_AUDIENCES', ''))),

    /*
    |--------------------------------------------------------------------------
    | Guard
    |--------------------------------------------------------------------------
    |
    | Name of the guard the authenticated MCP user is placed on. It is
    | registered automatically with the "keycloak" driver if it is missing.
    |
    */

    'guard' => 'keycloak-mcp',

    /*
    |--------------------------------------------------------------------------
    | Users
    |--------------------------------------------------------------------------
    |
    | Create/update local users on MCP requests (uses laravel-keycloak's
    | provisioner and its keycloak.users.mode setting).
    |
    */

    'sync_users' => true,

    /*
    |--------------------------------------------------------------------------
    | Protected resource metadata (RFC 9728)
    |--------------------------------------------------------------------------
    */

    'metadata' => [
        'routes' => true,
        'resource_name' => env('KEYCLOAK_MCP_RESOURCE_NAME', env('APP_NAME')),
        'resource_documentation' => env('KEYCLOAK_MCP_DOCUMENTATION'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Downstream token exchange
    |--------------------------------------------------------------------------
    |
    | Exchanged tokens are cached per Keycloak session, audience and scopes
    | until shortly before they expire.
    |
    */

    'downstream' => [
        'cache_margin' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit
    |--------------------------------------------------------------------------
    |
    | Dispatch McpToolInvoked for every tools/call. Arguments are never
    | included unless log_arguments is true.
    |
    */

    'audit' => [
        'events' => true,
        'log_arguments' => false,
    ],

];
