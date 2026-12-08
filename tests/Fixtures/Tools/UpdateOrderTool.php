<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Fixtures\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresScope;

#[Description('Updates an order.')]
#[RequiresScope('orders:write')]
class UpdateOrderTool extends Tool
{
    public function handle(Request $request): Response
    {
        return Response::text('updated');
    }
}
