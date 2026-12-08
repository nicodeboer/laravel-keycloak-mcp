<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Console;

use Illuminate\Console\Command;
use NicoDeBoer\Keycloak\Support\HttpClient;
use NicoDeBoer\Keycloak\Support\Realm;
use NicoDeBoer\Keycloak\Token\TokenValidator;
use NicoDeBoer\KeycloakMcp\KeycloakMcp;
use Throwable;

/**
 * Checks the MCP setup: registered servers, Keycloak's RFC 8414 metadata
 * (which MCP clients read) and, optionally, a real token.
 */
final class CheckCommand extends Command
{
    protected $signature = 'keycloak-mcp:check {--token= : An access token to check against the servers}';

    protected $description = 'Check Keycloak-protected MCP servers and the Keycloak authorization server metadata';

    public function handle(KeycloakMcp $mcp, Realm $realm, HttpClient $http, TokenValidator $validator): int
    {
        $ok = true;
        $servers = $mcp->servers();

        if ($servers === []) {
            $this->components->error('No servers registered. Use KeycloakMcp::web() in routes/ai.php.');

            return self::FAILURE;
        }

        foreach ($servers as $server) {
            $this->components->twoColumnDetail("<fg=cyan>{$server->uri}</>", $server->serverClass);
            $this->components->twoColumnDetail('  resource', $server->resourceUrl());
            $this->components->twoColumnDetail('  metadata', $server->metadataUrl());
            $this->components->twoColumnDetail('  scopes', implode(' ', $mcp->baseScopes($server)));
        }

        $this->newLine();
        $issuer = $realm->issuer();
        $parts = parse_url($issuer);
        $metadataUrl = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '')
            .'/.well-known/oauth-authorization-server'.($parts['path'] ?? '');

        try {
            $metadata = $http->request()->get($metadataUrl)->throw()->json();
            $ok = $this->check('Authorization server metadata (RFC 8414)', ($metadata['issuer'] ?? null) === $issuer, $metadataUrl) && $ok;
            $ok = $this->check('PKCE S256 advertised', in_array('S256', $metadata['code_challenge_methods_supported'] ?? [], true)) && $ok;
            $this->check('Dynamic client registration', isset($metadata['registration_endpoint']), $metadata['registration_endpoint'] ?? 'not advertised', warnOnly: true);
            $this->check('Client ID Metadata Documents', (bool) ($metadata['client_id_metadata_document_supported'] ?? false), 'needs --features=cimd', warnOnly: true);
        } catch (Throwable $e) {
            $ok = $this->check('Authorization server metadata (RFC 8414)', false, $e->getMessage()." ({$metadataUrl}); Keycloak 26.4+ required");
        }

        $this->components->twoColumnDetail('Audience mode', (string) config('keycloak-mcp.audience_mode'));

        if (is_string($jwt = $this->option('token'))) {
            $ok = $this->checkToken($jwt, $mcp, $validator) && $ok;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function checkToken(string $jwt, KeycloakMcp $mcp, TokenValidator $validator): bool
    {
        $this->newLine();

        try {
            $token = $validator->decode($jwt);
        } catch (Throwable $e) {
            return $this->check('Token', false, $e->getMessage());
        }

        $this->components->twoColumnDetail('Token aud', implode(' ', $token->audience()));
        $this->components->twoColumnDetail('Token scope', implode(' ', $token->scopes()));
        $ok = true;

        foreach ($mcp->servers() as $server) {
            $audience = array_map(fn ($a) => rtrim($a, '/'), $token->audience());
            $ok = $this->check("  accepted by {$server->uri}", in_array($server->resourceUrl(), $audience, true)
                && array_diff($mcp->baseScopes($server), $token->scopes()) === [], $server->resourceUrl()) && $ok;
        }

        return $ok;
    }

    private function check(string $label, bool $passed, ?string $detail = null, bool $warnOnly = false): bool
    {
        $status = $passed ? '<fg=green>OK</>' : ($warnOnly ? '<fg=yellow>NO</>' : '<fg=red>FAIL</>');
        $this->components->twoColumnDetail($label, trim($status.' '.($detail ?? '')));

        return $passed || $warnOnly;
    }
}
