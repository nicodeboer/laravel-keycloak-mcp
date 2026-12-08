<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Fixtures\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use NicoDeBoer\KeycloakMcp\Facades\KeycloakMcp;

#[Description('Calls the invoices API on behalf of the user.')]
class DownstreamTool extends Tool
{
    public function handle(Request $request): Response
    {
        $invoices = KeycloakMcp::downstream('invoices-api', ['invoices:read'])
            ->get('https://invoices.test/api/invoices')
            ->json('count');

        return Response::text("invoices: {$invoices}");
    }
}
