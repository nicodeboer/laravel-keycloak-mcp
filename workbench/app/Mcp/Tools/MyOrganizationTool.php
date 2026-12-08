<?php

declare(strict_types=1);

namespace Workbench\App\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use NicoDeBoer\Keycloak\Facades\Keycloak;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresOrganization;
use NicoDeBoer\KeycloakMcp\Concerns\AuthorizesWithKeycloak;

#[Name('my-organization')]
#[Description('Shows the active Keycloak organization. Select one with the X-Organization header when you belong to several.')]
#[RequiresOrganization]
class MyOrganizationTool extends Tool
{
    use AuthorizesWithKeycloak;

    public function handle(Request $request): Response
    {
        return Response::text('Active organization: '.Keycloak::organization()->alias);
    }
}
