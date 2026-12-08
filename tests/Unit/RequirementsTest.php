<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Unit;

use NicoDeBoer\Keycloak\Token\KeycloakToken;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresOrganization;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresRole;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresScope;
use NicoDeBoer\KeycloakMcp\Support\Requirements;
use PHPUnit\Framework\TestCase;

#[RequiresScope('a', 'b')]
#[RequiresScope('c')]
#[RequiresRole('admin', 'billing:manager')]
#[RequiresRole('staff')]
#[RequiresOrganization('acme')]
final class Guarded
{
}

final class RequirementsTest extends TestCase
{
    public function test_reads_repeated_attributes(): void
    {
        $r = Requirements::for(Guarded::class);

        $this->assertSame(['a', 'b', 'c'], $r->scopes);
        $this->assertSame([['admin', 'billing:manager'], ['staff']], $r->roleSets);
        $this->assertSame('acme', $r->organization?->alias);
        $this->assertFalse($r->isEmpty());
    }

    public function test_missing_scopes(): void
    {
        $token = new KeycloakToken('raw', ['scope' => 'openid a c']);

        $this->assertSame(['b'], Requirements::for(Guarded::class)->missingScopes($token));
    }

    public function test_role_sets_are_and_of_ors(): void
    {
        $r = Requirements::for(Guarded::class);

        $this->assertFalse($r->rolesSatisfied(new KeycloakToken('raw', ['realm_access' => ['roles' => ['admin']]])));
        $this->assertTrue($r->rolesSatisfied(new KeycloakToken('raw', ['realm_access' => ['roles' => ['admin', 'staff']]])));
        $this->assertTrue($r->rolesSatisfied(new KeycloakToken('raw', [
            'realm_access' => ['roles' => ['staff']],
            'resource_access' => ['billing' => ['roles' => ['manager']]],
        ])));
    }

    public function test_plain_class_has_no_requirements(): void
    {
        $this->assertTrue(Requirements::for(\stdClass::class)->isEmpty());
    }
}
