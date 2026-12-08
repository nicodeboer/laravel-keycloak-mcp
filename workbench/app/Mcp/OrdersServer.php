<?php

declare(strict_types=1);

namespace Workbench\App\Mcp;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Workbench\App\Mcp\Tools\AdminReportTool;
use Workbench\App\Mcp\Tools\InvoiceCountTool;
use Workbench\App\Mcp\Tools\ListOrdersTool;
use Workbench\App\Mcp\Tools\MyOrganizationTool;
use Workbench\App\Mcp\Tools\UpdateOrderTool;

#[Name('Orders (demo)')]
#[Version('1.0.0')]
#[Instructions('Demo server for laravel-keycloak-mcp. Each tool shows one kind of Keycloak authorization.')]
class OrdersServer extends Server
{
    protected array $tools = [
        ListOrdersTool::class,
        UpdateOrderTool::class,
        AdminReportTool::class,
        MyOrganizationTool::class,
        InvoiceCountTool::class,
    ];
}
