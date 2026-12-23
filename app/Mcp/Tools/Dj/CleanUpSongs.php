<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Api\ApiTokenAbility;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\User;
use App\Services\Dj\Matching\CanonicalCleaner;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
class CleanUpSongs extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'clean_up_songs';

    protected string $description = 'Deletes songs that aren\'t in any library\'s latest import, on a setlist, requested, played or tagged by hand, with their missing library tracks, and artists left with no songs. Verified ones are kept. Without confirm, it only lists what would be deleted: show the user, and call it again with confirm true once they agree. Can\'t be undone, but a re-import brings back anything still in a library.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'confirm' => $schema->boolean()->default(false)->description('true to delete; leave out to see what would be deleted'),
        ];
    }

    public function ability(): ApiTokenAbility
    {
        return ApiTokenAbility::McpDjMerge;
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', CanonicalTrack::class) && $user->can('update', CanonicalTrack::class);
    }

    protected function changesContent(): bool
    {
        return true;
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $confirm = (bool) ($request->validate(['confirm' => ['nullable', 'boolean']])['confirm'] ?? false);
        $cleaner = app(CanonicalCleaner::class);

        if (! $confirm) {
            $preview = $cleaner->preview();

            return $this->result([
                'deleted' => false,
                'songs' => $preview['tracks']->map(fn (CanonicalTrack $song) => ['id' => $song->id, 'title' => $song->title, 'artist' => $song->artist?->name])->values()->all(),
                'artists' => $preview['artists']->map(fn (CanonicalArtist $artist) => ['id' => $artist->id, 'name' => $artist->name])->values()->all(),
            ]);
        }

        $counts = $cleaner->run();
        $call->changed(['songs_deleted' => 0, 'artists_deleted' => 0], ['songs_deleted' => $counts['tracks'], 'artists_deleted' => $counts['artists']]);

        return $this->result(['deleted' => true, 'songs_deleted' => $counts['tracks'], 'artists_deleted' => $counts['artists']]);
    }
}
