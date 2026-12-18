<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalArtist;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class SearchArtists extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'search_artists';

    protected string $description = 'Artists (each counted once across the DJ\'s libraries) by name, in name order, with how many library artists and songs they have.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of the name'),
            'verified' => $schema->boolean()->description('Only artists a person has checked (true), or only those they haven\'t (false)'),
            'limit' => $schema->integer()->min(1)->max(200)->default(50),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', CanonicalArtist::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'verified' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));

        $artists = CanonicalArtist::query()
            ->withCount(['libraryArtists', 'tracks'])
            ->when($search !== '', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))
            ->when(isset($validated['verified']), fn (Builder $query) => $validated['verified'] ? $query->whereNotNull('verified_at') : $query->whereNull('verified_at'))
            ->orderBy('name')
            ->limit((int) ($validated['limit'] ?? 50))
            ->get();

        return $this->result([
            'artists' => $artists->map(fn (CanonicalArtist $artist) => $this->artistSummary($artist))->values()->all(),
        ]);
    }
}
