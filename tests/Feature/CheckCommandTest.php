<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Feature;

use Illuminate\Support\Facades\Http;
use NicoDeBoer\KeycloakMcp\Tests\TestCase;

final class CheckCommandTest extends TestCase
{
    private const AS_METADATA = 'https://kc.test/.well-known/oauth-authorization-server/realms/demo';

    public function test_passes_with_rfc8414_metadata(): void
    {
        Http::fake([self::AS_METADATA => Http::response([
            'issuer' => self::ISSUER,
            'code_challenge_methods_supported' => ['plain', 'S256'],
            'registration_endpoint' => 'https://kc.test/realms/demo/clients-registrations/openid-connect',
        ])]);

        $this->artisan('keycloak-mcp:check')
            ->expectsOutputToContain('mcp/orders')
            ->assertSuccessful();
    }

    public function test_fails_without_pkce(): void
    {
        Http::fake([self::AS_METADATA => Http::response(['issuer' => self::ISSUER])]);

        $this->artisan('keycloak-mcp:check')->assertFailed();
    }

    public function test_checks_a_token(): void
    {
        $this->fakeKeycloak();
        Http::fake([self::AS_METADATA => Http::response(['issuer' => self::ISSUER, 'code_challenge_methods_supported' => ['S256']])]);

        $good = $this->keycloakToken(['aud' => [self::RESOURCE], 'scope' => 'openid mcp:tools']);
        $bad = $this->keycloakToken(['aud' => ['account'], 'scope' => 'openid']);

        $this->artisan('keycloak-mcp:check', ['--token' => $good])->assertSuccessful();
        $this->artisan('keycloak-mcp:check', ['--token' => $bad])->assertFailed();
    }
}
