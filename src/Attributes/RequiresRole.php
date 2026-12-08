<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Attributes;

use Attribute;

/**
 * The user must have at least ONE of these roles: a realm role ("admin") or
 * a client role ("orders-api:viewer"). Without it the primitive is hidden
 * from listings and cannot be called.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class RequiresRole
{
    /** @var list<string> */
    public array $roles;

    public function __construct(string ...$roles)
    {
        $this->roles = array_values($roles);
    }
}
