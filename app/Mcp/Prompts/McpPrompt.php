<?php

namespace App\Mcp\Prompts;

use App\Mcp\Tools\McpTool;
use Laravel\Mcp\Server\Prompt;

/**
 * A prompt on a tenant MCP server: instructions for a common job, written for the assistant. A
 * prompt is only listed when the token can use every tool it relies on (see McpTool::shouldRegister()),
 * so it never sends the assistant to a tool it can't call.
 */
abstract class McpPrompt extends Prompt
{
    /**
     * The tools the prompt's job needs
     *
     * @return array<int, class-string<McpTool>>
     */
    abstract protected function tools(): array;

    public function shouldRegister(): bool
    {
        return collect($this->tools())->every(fn (string $tool): bool => $this->canUse($tool));
    }

    /**
     * Whether the token can use a tool, e.g. to mention it only when it can
     *
     * @param  class-string<McpTool>  $tool
     */
    protected function canUse(string $tool): bool
    {
        return app($tool)->shouldRegister();
    }
}
