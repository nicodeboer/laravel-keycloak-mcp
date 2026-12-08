<?php

declare(strict_types=1);

namespace Workbench\App\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use NicoDeBoer\KeycloakMcp\Facades\KeycloakMcp;

#[Name('invoice-count')]
#[Description('Asks the invoices API how many invoices there are, on behalf of the user (token exchange).')]
class InvoiceCountTool extends Tool
{
    public function handle(Request $request): ResponseFactory
    {
        $result = KeycloakMcp::downstream('invoices-api')->get(url('/api/invoices'))->throw()->json();

        return Response::structured($result);
    }
}
