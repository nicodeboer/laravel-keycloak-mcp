<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Http\Controllers;

use Illuminate\Http\JsonResponse;
use NicoDeBoer\KeycloakMcp\KeycloakMcp;

/**
 * GET /.well-known/oauth-protected-resource[/<server path>] (RFC 9728).
 */
final class ProtectedResourceMetadataController
{
    public function __invoke(KeycloakMcp $mcp, ?string $path = null): JsonResponse
    {
        $server = $path === null || $path === ''
            ? (array_values($mcp->servers())[0] ?? null)
            : $mcp->server($path);

        if ($server === null) {
            return new JsonResponse(['error' => 'not_found'], 404);
        }

        return new JsonResponse($mcp->metadata($server), 200, [
            'Cache-Control' => 'public, max-age=3600',
            // Public document; browser-based MCP clients fetch it cross-origin.
            'Access-Control-Allow-Origin' => '*',
        ], JSON_UNESCAPED_SLASHES);
    }
}
