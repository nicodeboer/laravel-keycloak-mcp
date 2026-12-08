<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use NicoDeBoer\Keycloak\OAuth\OidcClient;
use NicoDeBoer\KeycloakMcp\Tests\TestCase;

final class DownstreamTest extends TestCase
{
    private const TOKEN_URL = 'https://kc.test/realms/demo/protocol/openid-connect/token';

    public function test_downstream_call_uses_exchanged_token_never_the_inbound_one(): void
    {
        $this->fakeKeycloak();
        $inbound = $this->keycloakToken(['aud' => [self::RESOURCE, 'orders-mcp'], 'azp' => 'mcp-client', 'scope' => 'openid mcp:tools', 'sid' => 's1']);

        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'exchanged-token', 'expires_in' => 300]),
            'https://invoices.test/*' => Http::response(['count' => 3]),
        ]);

        $this->withToken($inbound)->callMcpTool('mcp/orders', 'downstream-tool')
            ->assertJsonPath('result.content.0.text', 'invoices: 3');

        Http::assertSent(fn (Request $r) => $r->url() === self::TOKEN_URL
            && $r['grant_type'] === OidcClient::GRANT_TOKEN_EXCHANGE
            && $r['subject_token'] === $inbound
            && $r['audience'] === 'invoices-api'
            && $r['scope'] === 'invoices:read');

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://invoices.test/')
            && $r->hasHeader('Authorization', 'Bearer exchanged-token'));

        Http::assertNotSent(fn (Request $r) => str_starts_with($r->url(), 'https://invoices.test/')
            && $r->hasHeader('Authorization', 'Bearer '.$inbound));
    }

    public function test_exchanged_token_is_cached_per_session(): void
    {
        $this->fakeKeycloak();
        $inbound = $this->keycloakToken(['aud' => [self::RESOURCE], 'scope' => 'openid mcp:tools', 'sid' => 's1']);

        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'exchanged-token', 'expires_in' => 300]),
            'https://invoices.test/*' => Http::response(['count' => 3]),
        ]);

        $this->withToken($inbound)->callMcpTool('mcp/orders', 'downstream-tool');
        $this->withToken($inbound)->callMcpTool('mcp/orders', 'downstream-tool');

        Http::assertSentCount(1 /* jwks */ + 1 /* exchange */ + 2 /* invoices */);
    }
}
