<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Fixtures;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use NicoDeBoer\KeycloakMcp\Tests\Fixtures\Tools\AdminTool;
use NicoDeBoer\KeycloakMcp\Tests\Fixtures\Tools\DownstreamTool;
use NicoDeBoer\KeycloakMcp\Tests\Fixtures\Tools\ListOrdersTool;
use NicoDeBoer\KeycloakMcp\Tests\Fixtures\Tools\OrganizationTool;
use NicoDeBoer\KeycloakMcp\Tests\Fixtures\Tools\UpdateOrderTool;

#[Name('Orders')]
#[Version('1.0.0')]
class OrdersServer extends Server
{
    protected array $tools = [
        ListOrdersTool::class,
        UpdateOrderTool::class,
        AdminTool::class,
        OrganizationTool::class,
        DownstreamTool::class,
    ];

    protected array $prompts = [
        ReportPrompt::class,
    ];
}
