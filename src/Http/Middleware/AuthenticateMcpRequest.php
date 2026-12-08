<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use NicoDeBoer\Keycloak\Exceptions\InvalidTokenException;
use NicoDeBoer\Keycloak\KeycloakManager;
use NicoDeBoer\Keycloak\Tenancy\TenantManager;
use NicoDeBoer\Keycloak\Token\KeycloakToken;
use NicoDeBoer\Keycloak\Token\TokenValidator;
use NicoDeBoer\Keycloak\Users\UserProvisioner;
use NicoDeBoer\KeycloakMcp\Events\McpToolInvoked;
use NicoDeBoer\KeycloakMcp\KeycloakMcp;
use NicoDeBoer\KeycloakMcp\Support\Challenge;
use NicoDeBoer\KeycloakMcp\Support\PrimitiveRegistry;
use NicoDeBoer\KeycloakMcp\Support\ProtectedServer;
use NicoDeBoer\KeycloakMcp\Support\Requirements;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes an MCP endpoint an OAuth 2.1 resource server backed by Keycloak.
 *
 *  1. Bearer token required; otherwise 401 with resource_metadata + scope.
 *  2. Signature, issuer, expiry and typ validated offline (laravel-keycloak).
 *  3. "aud" must contain this server's resource URL (RFC 8707 audience
 *     binding); azp alone is not enough.
 *  4. Base scopes required; otherwise 403 insufficient_scope.
 *  5. For tools/call and prompts/get the target's attributes are checked
 *     before dispatch: missing scopes → 403 step-up, missing roles → "not
 *     found", missing organization → tool error.
 *  6. The user is placed on the MCP guard and the token on KeycloakManager.
 */
final class AuthenticateMcpRequest
{
    public function __construct(
        private readonly KeycloakMcp $mcp,
        private readonly TokenValidator $validator,
        private readonly UserProvisioner $users,
        private readonly KeycloakManager $keycloak,
        private readonly TenantManager $tenants,
        private readonly PrimitiveRegistry $primitives,
        private readonly Auth $auth,
        private readonly Dispatcher $events,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $server = $this->mcp->serverFor($request)
            ?? throw new RuntimeException('Route is not registered with KeycloakMcp::web().');

        $baseScopes = $this->mcp->baseScopes($server);
        $jwt = $request->bearerToken();

        if ($jwt === null || $jwt === '') {
            return Challenge::unauthorized($server, $baseScopes);
        }

        try {
            $token = $this->authenticate($jwt, $server);
        } catch (InvalidTokenException $e) {
            return Challenge::unauthorized($server, $baseScopes, 'invalid_token', $e->getMessage());
        }

        if (($missing = array_values(array_diff($baseScopes, $token->scopes()))) !== []) {
            return Challenge::insufficientScope($server, $this->scopeSet($server, $token, $missing), 'Missing scope: '.implode(' ', $missing));
        }

        $user = $this->users->resolve($token, (bool) config('keycloak-mcp.sync_users', true));

        if ($user === null) {
            return Challenge::unauthorized($server, $baseScopes, 'invalid_token', 'No account is available for this user.');
        }

        $this->login($request, $token, $user);

        $call = $this->rpcCall($request);

        if ($call === null) {
            return $next($request);
        }

        $started = microtime(true);
        $denied = $this->authorizeCall($request, $server, $token, $call);

        if ($denied !== null) {
            $this->audit($server, $call, $token, $user, false, $denied[1], $started);

            return $denied[0];
        }

        $response = $next($request);

        $this->audit($server, $call, $token, $user, $response->getStatusCode() < 400, null, $started);

        return $response;
    }

    private function authenticate(string $jwt, ProtectedServer $server): KeycloakToken
    {
        $token = $this->validator->decode($jwt);

        if ($token->type() !== null && strcasecmp($token->type(), TokenValidator::TYPE_ACCESS) !== 0) {
            throw new InvalidTokenException('Not an access token.');
        }

        $accepted = array_map(
            static fn (string $aud) => rtrim($aud, '/'),
            [$server->resourceUrl(), ...(config('keycloak-mcp.accepted_audiences') ?? [])],
        );

        $audience = array_map(static fn (string $aud) => rtrim($aud, '/'), $token->audience());

        if (array_intersect($accepted, $audience) === []) {
            throw new InvalidTokenException('Token audience does not include this MCP server.');
        }

        return $token;
    }

    private function login(Request $request, KeycloakToken $token, Authenticatable $user): void
    {
        if (method_exists($user, 'setKeycloakToken')) {
            $user->setKeycloakToken($token);
        }

        $guard = (string) config('keycloak-mcp.guard', 'keycloak-mcp');

        $this->keycloak->setToken($token);
        $this->auth->guard($guard)->setUser($user);
        $this->auth->shouldUse($guard);
        $request->setUserResolver(fn () => $user);
        $this->tenants->setRequest($request);
    }

    /**
     * @param  array{method: string, name: string, id: int|string|null, arguments: array<string, mixed>}  $call
     * @return array{0: Response, 1: string}|null  denial response + reason, or null when allowed
     */
    private function authorizeCall(Request $request, ProtectedServer $server, KeycloakToken $token, array $call): ?array
    {
        $class = $call['method'] === 'tools/call'
            ? $this->primitives->tool($server->serverClass, $call['name'])
            : $this->primitives->prompt($server->serverClass, $call['name']);

        if ($class === null) {
            return null; // unknown names are answered by laravel/mcp itself
        }

        $requirements = Requirements::for($class);

        if (($missing = $requirements->missingScopes($token)) !== []) {
            return [
                Challenge::insufficientScope($server, $this->scopeSet($server, $token, $missing), "[{$call['name']}] requires scope: ".implode(' ', $missing)),
                'insufficient_scope',
            ];
        }

        if (! $requirements->rolesSatisfied($token)) {
            $kind = $call['method'] === 'tools/call' ? 'Tool' : 'Prompt';

            // Same answer as for a hidden primitive: do not reveal it exists.
            return [$this->rpcError($call['id'], -32602, "{$kind} [{$call['name']}] not found."), 'missing_role'];
        }

        if ($requirements->organization !== null) {
            $alias = $requirements->organization->alias;
            $organization = $alias !== null
                ? $this->tenants->switchTo($alias, remember: false)
                : $this->tenants->current();

            if ($organization === null) {
                $known = implode(', ', array_keys($this->tenants->memberships())) ?: 'none';
                $message = $alias !== null
                    ? "You are not a member of organization [{$alias}]."
                    : "Select an organization with the X-Organization header. Your organizations: {$known}.";

                return [
                    $call['method'] === 'tools/call'
                        ? $this->toolError($call['id'], $message)
                        : $this->rpcError($call['id'], -32602, $message),
                    'missing_organization',
                ];
            }
        }

        return null;
    }

    /**
     * Scopes to request on step-up: the base scopes, the scopes the token
     * already has that this server knows, plus the missing ones, so the client
     * keeps what it was granted (MCP spec "recommended approach").
     *
     * @param  list<string>  $missing
     * @return list<string>
     */
    private function scopeSet(ProtectedServer $server, KeycloakToken $token, array $missing): array
    {
        $known = [...$this->mcp->baseScopes($server), ...$this->primitives->declaredScopes($server->serverClass)];

        return array_values(array_unique([
            ...$this->mcp->baseScopes($server),
            ...array_intersect($token->scopes(), $known),
            ...$missing,
        ]));
    }

    /**
     * @return array{method: string, name: string, id: int|string|null, arguments: array<string, mixed>}|null
     */
    private function rpcCall(Request $request): ?array
    {
        $body = json_decode((string) $request->getContent(), true);

        if (! is_array($body) || array_is_list($body)) {
            return null;
        }

        $method = $body['method'] ?? null;
        $name = $body['params']['name'] ?? null;

        if (! in_array($method, ['tools/call', 'prompts/get'], true) || ! is_string($name)) {
            return null;
        }

        $id = $body['id'] ?? null;

        return [
            'method' => $method,
            'name' => $name,
            'id' => is_int($id) || is_string($id) ? $id : null,
            'arguments' => is_array($body['params']['arguments'] ?? null) ? $body['params']['arguments'] : [],
        ];
    }

    private function rpcError(int|string|null $id, int $code, string $message): JsonResponse
    {
        return new JsonResponse(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]]);
    }

    private function toolError(int|string|null $id, string $message): JsonResponse
    {
        return new JsonResponse(['jsonrpc' => '2.0', 'id' => $id, 'result' => [
            'content' => [['type' => 'text', 'text' => $message]],
            'isError' => true,
        ]]);
    }

    /**
     * @param  array{method: string, name: string, id: int|string|null, arguments: array<string, mixed>}  $call
     */
    private function audit(ProtectedServer $server, array $call, KeycloakToken $token, Authenticatable $user, bool $allowed, ?string $reason, float $started): void
    {
        if ($call['method'] !== 'tools/call' || ! config('keycloak-mcp.audit.events', true)) {
            return;
        }

        $this->events->dispatch(new McpToolInvoked(
            server: $server->uri,
            tool: $call['name'],
            subject: $token->subject() ?: null,
            user: $user,
            organization: $this->tenants->current()?->alias,
            allowed: $allowed,
            reason: $reason,
            durationMs: round((microtime(true) - $started) * 1000, 2),
            arguments: config('keycloak-mcp.audit.log_arguments', false) ? $call['arguments'] : null,
        ));
    }
}
