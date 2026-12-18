<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsSetlistTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\SongList;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListSetlists extends McpTool
{
    use IsSetlistTool;

    protected string $name = 'list_setlists';

    protected string $description = 'The DJ\'s setlists, most recently changed first: planned lists of songs for a gig, e.g. a wedding\'s must plays, maybes and do not plays, with how many of each. Use get_setlist for the songs.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Only setlists whose name, or gig\'s name, contains this'),
            'gig_id' => $schema->integer()->description('Only this gig\'s setlists'),
            'limit' => $schema->integer()->min(1)->max(200)->default(50),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', SongList::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'gig_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));

        $setlists = $this->setlists()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', "%{$search}%")
                ->orWhereHas('gig', fn (Builder $gig) => $gig->whereLike('name', "%{$search}%"))))
            ->when(isset($validated['gig_id']), fn (Builder $query) => $query->where('gig_id', (int) $validated['gig_id']))
            ->latest('updated_at')
            ->limit((int) ($validated['limit'] ?? 50))
            ->get();

        return $this->result([
            'setlists' => $setlists->map(fn (SongList $setlist) => $this->setlistSummary($setlist))->values()->all(),
        ]);
    }
}
