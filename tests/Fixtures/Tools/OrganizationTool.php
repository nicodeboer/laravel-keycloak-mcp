<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Fixtures\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use NicoDeBoer\Keycloak\Facades\Keycloak;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresOrganization;
use NicoDeBoer\KeycloakMcp\Concerns\AuthorizesWithKeycloak;

#[Description('Shows the active organization.')]
#[RequiresOrganization]
class OrganizationTool extends Tool
{
    use AuthorizesWithKeycloak;

    public function handle(Request $request): Response
    {
        return Response::text('organization '.Keycloak::organization()?->alias);
    }
}
