<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Illuminate\Routing\Route web(string $uri, string $serverClass, ?string $resource = null, list<string> $scopes = [])
 * @method static array<string, \NicoDeBoer\KeycloakMcp\Support\ProtectedServer> servers()
 * @method static \NicoDeBoer\KeycloakMcp\Support\ProtectedServer|null server(string $uri)
 * @method static array<string, mixed> metadata(\NicoDeBoer\KeycloakMcp\Support\ProtectedServer $server)
 * @method static \Illuminate\Http\Client\PendingRequest downstream(string $audience, list<string> $scopes = [])
 * @method static string downstreamToken(string $audience, list<string> $scopes = [])
 *
 * @see \NicoDeBoer\KeycloakMcp\KeycloakMcp
 */
final class KeycloakMcp extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \NicoDeBoer\KeycloakMcp\KeycloakMcp::class;
    }
}
