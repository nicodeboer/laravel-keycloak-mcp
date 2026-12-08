<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Unit;

use NicoDeBoer\KeycloakMcp\Support\Challenge;
use PHPUnit\Framework\TestCase;

final class ChallengeTest extends TestCase
{
    public function test_header_skips_empty_params_and_escapes_quotes(): void
    {
        $this->assertSame(
            'Bearer error="invalid_token", error_description="bad \"token\""',
            Challenge::header(['error' => 'invalid_token', 'error_description' => 'bad "token"', 'scope' => '', 'resource_metadata' => null]),
        );
    }

    public function test_bare_bearer(): void
    {
        $this->assertSame('Bearer', Challenge::header([]));
    }
}
