<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Attributes;

use Attribute;

/**
 * The token must carry ALL these scopes. Missing scopes lead to HTTP 403
 * with error="insufficient_scope", so MCP clients can step up.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class RequiresScope
{
    /** @var list<string> */
    public array $scopes;

    public function __construct(string ...$scopes)
    {
        $this->scopes = array_values($scopes);
    }
}
