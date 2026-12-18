<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\HistorySession;
use App\Models\Settings\DjSettings;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListHistorySessions extends McpTool
{
    use IsHistoryTool;

    protected string $name = 'list_history_sessions';

    protected string $description = 'The DJ\'s play history sessions, newest first, with their times (UTC), number of plays, linked gig and whether stats count them. Superseded sessions are live plays an imported session already covers.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'linked' => $schema->string()->enum(['linked', 'unlinked'])->description('Only sessions linked to a gig, or only those that aren\'t'),
            'gig_id' => $schema->integer()->description('Only the sessions linked to this gig'),
            'in_stats' => $schema->boolean()->description('Only sessions stats count (true), or only those left out (false)'),
            'from' => $schema->string()->format('date')->description('Only sessions starting on or after this day (Y-m-d, in the DJ\'s timezone)'),
            'to' => $schema->string()->format('date')->description('Only sessions starting on or before this day'),
            'search' => $schema->string()->description('Only sessions whose name contains this'),
            'limit' => $schema->integer()->min(1)->max(200)->default(50),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', HistorySession::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'linked' => ['nullable', Rule::in(['linked', 'unlinked'])],
            'gig_id' => ['nullable', 'integer'],
            'in_stats' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $linked = $validated['linked'] ?? null;

        $sessions = HistorySession::query()
            ->with(['gig', 'library'])
            ->withCount('plays')
            ->when($linked === 'linked', fn (Builder $query) => $query->whereNotNull('gig_id'))
            ->when($linked === 'unlinked', fn (Builder $query) => $query->whereNull('gig_id'))
            ->when(isset($validated['gig_id']), fn (Builder $query) => $query->where('gig_id', (int) $validated['gig_id']))
            ->when(isset($validated['in_stats']), fn (Builder $query) => $query->where('include_in_stats', (bool) $validated['in_stats']))
            ->when(isset($validated['from']), fn (Builder $query) => $query->where('started_at', '>=', $this->startOfDay($validated['from'])))
            ->when(isset($validated['to']), fn (Builder $query) => $query->where('started_at', '<', $this->startOfDay($validated['to'])->addDay()))
            ->when(filled($validated['search'] ?? null), fn (Builder $query) => $query->whereLike('name', '%'.$validated['search'].'%'))
            ->latest('started_at')
            ->limit((int) ($validated['limit'] ?? 50))
            ->get();

        return $this->result([
            'timezone' => app(DjSettings::class)->default_timezone,
            'sessions' => $sessions->map(fn (HistorySession $session) => $this->sessionData($session))->all(),
        ]);
    }
}
