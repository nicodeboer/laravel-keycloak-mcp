<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Concerns;

use NicoDeBoer\Keycloak\KeycloakManager;
use NicoDeBoer\Keycloak\Tenancy\TenantManager;
use NicoDeBoer\KeycloakMcp\Support\Requirements;

/**
 * For tools, prompts and resources: hides the primitive from listings (and
 * from calls) when the user lacks the roles or organization membership its
 * #[RequiresRole] / #[RequiresOrganization] attributes ask for.
 *
 * Scopes do not hide a primitive: the client must see it to step up.
 * Override keycloakAllows() to add your own rule.
 */
trait AuthorizesWithKeycloak
{
    public function shouldRegister(): bool
    {
        $token = app(KeycloakManager::class)->token();

        if ($token === null) {
            return false;
        }

        $requirements = Requirements::for($this);

        if (! $requirements->rolesSatisfied($token)) {
            return false;
        }

        if ($requirements->organization !== null) {
            $memberships = app(TenantManager::class)->memberships();

            if ($memberships === []
                || ($requirements->organization->alias !== null && ! array_key_exists($requirements->organization->alias, $memberships))) {
                return false;
            }
        }

        return $this->keycloakAllows();
    }

    protected function keycloakAllows(): bool
    {
        return true;
    }
}
