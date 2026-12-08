<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Support;

use Illuminate\Http\JsonResponse;

/**
 * Builds RFC 6750 / RFC 9728 bearer challenges for MCP clients.
 */
final class Challenge
{
    /**
     * 401: no token, or an invalid one. Tells the client where the metadata is
     * and which scopes to request.
     *
     * @param  list<string>  $scopes
     */
    public static function unauthorized(ProtectedServer $server, array $scopes, ?string $error = null, ?string $description = null): JsonResponse
    {
        return self::respond(401, [
            'error' => $error,
            'error_description' => $description,
            'resource_metadata' => $server->metadataUrl(),
            'scope' => implode(' ', $scopes),
        ], $description ?? 'Authentication required.');
    }

    /**
     * 403 insufficient_scope: the client should re-authorize with these scopes.
     *
     * @param  list<string>  $scopes  scopes to request (existing relevant + newly required)
     */
    public static function insufficientScope(ProtectedServer $server, array $scopes, string $description): JsonResponse
    {
        return self::respond(403, [
            'error' => 'insufficient_scope',
            'scope' => implode(' ', $scopes),
            'resource_metadata' => $server->metadataUrl(),
            'error_description' => $description,
        ], $description);
    }

    /**
     * @param  array<string, ?string>  $params
     */
    public static function header(array $params): string
    {
        $parts = [];

        foreach ($params as $key => $value) {
            if ($value !== null && $value !== '') {
                $parts[] = $key.'="'.addcslashes($value, '"\\').'"';
            }
        }

        return 'Bearer'.($parts ? ' '.implode(', ', $parts) : '');
    }

    /**
     * @param  array<string, ?string>  $params
     */
    private static function respond(int $status, array $params, string $message): JsonResponse
    {
        return new JsonResponse(['error' => $params['error'] ?? 'unauthorized', 'message' => $message], $status, [
            'WWW-Authenticate' => self::header($params),
            'Cache-Control' => 'no-store',
        ]);
    }
}
