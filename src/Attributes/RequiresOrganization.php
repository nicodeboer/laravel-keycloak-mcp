<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Attributes;

use Attribute;

/**
 * The call needs an active Keycloak organization the user belongs to
 * (selected with the X-Organization header, or the only membership).
 * Optionally a specific organization alias.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class RequiresOrganization
{
    public function __construct(public ?string $alias = null)
    {
    }
}
