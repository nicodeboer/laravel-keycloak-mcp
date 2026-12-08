<?php

declare(strict_types=1);

namespace Workbench\App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use NicoDeBoer\KeycloakMcp\Attributes\RequiresScope;

#[Name('update-order')]
#[Description('Changes the status of an order. Requires scope orders:write: clients without it get a step-up challenge.')]
#[IsDestructive]
#[RequiresScope('orders:write')]
class UpdateOrderTool extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'status' => ['required', 'in:open,shipped,cancelled']]);

        return Response::text("Order {$data['id']} is now {$data['status']}.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Order id')->required(),
            'status' => $schema->string()->enum(['open', 'shipped', 'cancelled'])->required(),
        ];
    }
}
