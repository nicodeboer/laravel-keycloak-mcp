<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Support;

use NicoDeBoer\Keycloak\Token\KeycloakToken;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresOrganization;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresRole;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresScope;
use ReflectionClass;

/**
 * The Keycloak requirements declared with attributes on a tool, prompt or
 * resource class.
 */
final readonly class Requirements
{
    /**
     * @param  list<string>  $scopes  all required
     * @param  list<list<string>>  $roleSets  every set must be satisfied by one of its roles
     */
    public function __construct(
        public array $scopes = [],
        public array $roleSets = [],
        public ?RequiresOrganization $organization = null,
    ) {
    }

    /**
     * @param  class-string|object  $primitive
     */
    public static function for(string|object $primitive): self
    {
        static $cache = [];

        $class = is_object($primitive) ? $primitive::class : $primitive;

        if (isset($cache[$class])) {
            return $cache[$class];
        }

        $reflection = new ReflectionClass($class);
        $scopes = [];
        $roleSets = [];

        foreach ($reflection->getAttributes(RequiresScope::class) as $attribute) {
            array_push($scopes, ...$attribute->newInstance()->scopes);
        }

        foreach ($reflection->getAttributes(RequiresRole::class) as $attribute) {
            $roleSets[] = $attribute->newInstance()->roles;
        }

        $organization = ($reflection->getAttributes(RequiresOrganization::class)[0] ?? null)?->newInstance();

        return $cache[$class] = new self(array_values(array_unique($scopes)), $roleSets, $organization);
    }

    public function isEmpty(): bool
    {
        return $this->scopes === [] && $this->roleSets === [] && $this->organization === null;
    }

    /**
     * @return list<string>
     */
    public function missingScopes(KeycloakToken $token): array
    {
        return array_values(array_diff($this->scopes, $token->scopes()));
    }

    public function rolesSatisfied(KeycloakToken $token): bool
    {
        foreach ($this->roleSets as $roles) {
            $granted = false;

            foreach ($roles as $role) {
                if (str_contains($role, ':')
                    ? $token->hasClientRole(...explode(':', $role, 2))
                    : $token->hasRole($role)) {
                    $granted = true;

                    break;
                }
            }

            if (! $granted) {
                return false;
            }
        }

        return true;
    }
}
