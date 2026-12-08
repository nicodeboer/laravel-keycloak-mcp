<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Tests\Feature;

use NicoDeBoer\KeycloakMcp\Tests\TestCase;

final class PromptTest extends TestCase
{
    private array $sales = ['realm_access' => ['roles' => ['sales']]];

    public function test_prompt_hidden_without_role(): void
    {
        $prompts = $this->actingAsMcpClient(['reports:read'])->mcpRequest('mcp/orders', 'prompts/list')->json('result.prompts');

        $this->assertSame([], array_column($prompts, 'name'));
    }

    public function test_prompt_without_scope_gets_step_up(): void
    {
        $this->actingAsMcpClient(claims: $this->sales)
            ->mcpRequest('mcp/orders', 'prompts/get', ['name' => 'report-prompt'])
            ->assertForbidden()
            ->assertHeader('WWW-Authenticate');
    }

    public function test_prompt_without_role_looks_unknown(): void
    {
        $this->actingAsMcpClient(['reports:read'])
            ->mcpRequest('mcp/orders', 'prompts/get', ['name' => 'report-prompt'])
            ->assertJsonPath('error.message', 'Prompt [report-prompt] not found.');
    }

    public function test_prompt_with_role_and_scope(): void
    {
        $this->actingAsMcpClient(['reports:read'], $this->sales)
            ->mcpRequest('mcp/orders', 'prompts/get', ['name' => 'report-prompt'])
            ->assertOk()
            ->assertJsonPath('result.messages.0.content.text', 'Write the monthly sales report.');
    }
}
