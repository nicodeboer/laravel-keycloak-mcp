<?php

declare(strict_types=1);

namespace Workbench\App\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-orders')]
#[Description('Lists the open orders. Needs only the base scope mcp:tools.')]
#[IsReadOnly]
class ListOrdersTool extends Tool
{
    public function handle(Request $request): ResponseFactory
    {
        return Response::structured([
            'user' => $request->user()?->email,
            'orders' => [
                ['id' => 1001, 'customer' => 'Acme Corp', 'status' => 'open'],
                ['id' => 1002, 'customer' => 'Globex', 'status' => 'open'],
            ],
        ]);
    }
}
