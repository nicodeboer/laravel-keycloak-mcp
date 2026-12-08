<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Fixtures\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresRole;
use NicoDeBoer\KeycloakMcp\Concerns\AuthorizesWithKeycloak;

#[Description('Administration.')]
#[RequiresRole('admin', 'orders-api:manager')]
class AdminTool extends Tool
{
    use AuthorizesWithKeycloak;

    public function handle(Request $request): Response
    {
        return Response::text('admin ok');
    }
}
