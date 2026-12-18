<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Queries\Tenant\Admin\Dj\AnnualDropQuery;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\Gig;
use App\Models\Settings\DjSettings;
use App\Models\User;
use App\Services\Authorisation\Enums\DjPermission;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetTopPlayed extends McpTool
{
    use IsHistoryTool;

    protected string $name = 'get_top_played';

    protected string $description = 'What the DJ played most between two days, as in the admin\'s annual drop: the top 10 songs and artists, totals, the most played BPM range and key. Plays at gigs only by default, leaving out practice.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->format('date')->required()->description('The first day (Y-m-d, in the DJ\'s timezone)'),
            'to' => $schema->string()->format('date')->required()->description('The last day'),
            'gigs_only' => $schema->boolean()->default(true),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', Gig::class) && $user->can(DjPermission::ViewStats);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'gigs_only' => ['nullable', 'boolean'],
        ]);

        return $this->result([
            'timezone' => app(DjSettings::class)->default_timezone,
            ...app(AnnualDropQuery::class)->handle(
                $this->startOfDay($validated['from']),
                $this->startOfDay($validated['to'])->addDay()->subSecond(),
                (bool) ($validated['gigs_only'] ?? true),
            ),
        ]);
    }
}
