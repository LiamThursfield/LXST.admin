<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryArtist;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetArtist extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'get_artist';

    protected string $description = 'An artist with the library artists counted as it (as each library spells them) and their songs (the first 100, by title).';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', CanonicalArtist::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate(['id' => ['required', 'integer']]);
        $artist = $this->findArtist((int) $validated['id']);
        $call->target('artist', $artist);

        $artist->load('libraryArtists.library');
        $songs = $artist->tracks()->with('artist')->withCount('libraryTracks')->orderBy('title')->limit(100)->get();

        return $this->result([
            'artist' => [
                ...$this->artistSummary($artist),
                'library_artists' => $artist->libraryArtists->map(fn (LibraryArtist $libraryArtist) => [
                    'id' => $libraryArtist->id,
                    'name' => $libraryArtist->name,
                    'library' => $libraryArtist->library->name,
                ])->values()->all(),
                'songs' => $songs->map(fn (CanonicalTrack $song) => $this->songSummary($song))->values()->all(),
            ],
        ]);
    }
}
