<?php

declare(strict_types=1);

namespace Workbench\App\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresRole;
use NicoDeBoer\KeycloakMcp\Concerns\AuthorizesWithKeycloak;

#[Name('admin-report')]
#[Description('Revenue report. Only visible to users with the realm role admin.')]
#[RequiresRole('admin')]
class AdminReportTool extends Tool
{
    use AuthorizesWithKeycloak;

    public function handle(Request $request): Response
    {
        return Response::text('Revenue this month: 42,000 EUR (demo data).');
    }
}
