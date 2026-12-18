<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\Gig;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListGigs extends McpTool
{
    use IsHistoryTool;

    protected string $name = 'list_gigs';

    protected string $description = 'The DJ\'s gigs, newest first, with their times (UTC), timezone, venue and how many history sessions are linked to them.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->format('date')->description('Only gigs ending on or after this day (Y-m-d, in the DJ\'s timezone)'),
            'to' => $schema->string()->format('date')->description('Only gigs starting on or before this day'),
            'search' => $schema->string()->description('Only gigs whose name, venue or location contains this'),
            'limit' => $schema->integer()->min(1)->max(200)->default(50),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', Gig::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $search = $validated['search'] ?? null;

        $gigs = Gig::query()
            ->withCount('historySessions')
            ->when(isset($validated['from']), fn (Builder $query) => $query->where('ends_at', '>=', $this->startOfDay($validated['from'])))
            ->when(isset($validated['to']), fn (Builder $query) => $query->where('starts_at', '<', $this->startOfDay($validated['to'])->addDay()))
            ->when(filled($search), fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('venue', "%{$search}%")
                ->orWhereLike('location', "%{$search}%")))
            ->latest('starts_at')
            ->limit((int) ($validated['limit'] ?? 50))
            ->get();

        return $this->result([
            'gigs' => $gigs->map(fn (Gig $gig) => [
                'id' => $gig->id,
                'name' => $gig->name,
                'venue' => $gig->venue,
                'location' => $gig->location,
                'starts_at' => $gig->starts_at->toIso8601String(),
                'ends_at' => $gig->ends_at->toIso8601String(),
                'timezone' => $gig->timezone,
                'is_listed' => $gig->is_listed,
                'history_sessions_count' => (int) $gig->getAttribute('history_sessions_count'),
                'url' => route('admin.dj.gigs.edit', $gig),
            ])->all(),
        ]);
    }
}
