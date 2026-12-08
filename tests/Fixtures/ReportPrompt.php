<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Fixtures;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresRole;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresScope;
use NicoDeBoer\KeycloakMcp\Concerns\AuthorizesWithKeycloak;

#[Description('Writes a sales report.')]
#[RequiresScope('reports:read')]
#[RequiresRole('sales')]
class ReportPrompt extends Prompt
{
    use AuthorizesWithKeycloak;

    public function handle(Request $request): Response
    {
        return Response::text('Write the monthly sales report.');
    }
}
