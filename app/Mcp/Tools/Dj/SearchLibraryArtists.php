<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\LibraryArtist;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class SearchLibraryArtists extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'search_library_artists';

    protected string $description = 'Artists as each of the DJ\'s libraries spells them, by name, with the artist each is counted as. Use with assign_library_artists, e.g. to count "Jay Z" in one library as "JAY-Z" when matching didn\'t.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of the name'),
            'unmatched' => $schema->boolean()->description('Only library artists not counted as any artist'),
            'library_id' => $schema->integer()->description('Only this library\'s artists'),
            'limit' => $schema->integer()->min(1)->max(200)->default(50),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', LibraryArtist::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'unmatched' => ['nullable', 'boolean'],
            'library_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));

        $artists = LibraryArtist::query()
            ->with(['library', 'canonicalArtist'])
            ->withCount('tracks')
            ->when($search !== '', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))
            ->when((bool) ($validated['unmatched'] ?? false), fn (Builder $query) => $query->whereNull('canonical_artist_id'))
            ->when(isset($validated['library_id']), fn (Builder $query) => $query->where('library_id', (int) $validated['library_id']))
            ->orderBy('name')
            ->limit((int) ($validated['limit'] ?? 50))
            ->get();

        return $this->result([
            'artists' => $artists->map(fn (LibraryArtist $artist) => [
                'id' => $artist->id,
                'name' => $artist->name,
                'library' => ['id' => $artist->library->id, 'name' => $artist->library->name],
                'tracks_count' => (int) $artist->getAttribute('tracks_count'),
                'artist' => $artist->canonicalArtist === null ? null : ['id' => $artist->canonicalArtist->id, 'name' => $artist->canonicalArtist->name],
            ])->values()->all(),
        ]);
    }
}
