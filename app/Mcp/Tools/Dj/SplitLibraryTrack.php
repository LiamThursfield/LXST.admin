<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Support\ToolRefused;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryTrack;
use App\Models\User;
use App\Services\Dj\Matching\CanonicalMerger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class SplitLibraryTrack extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'split_library_track';

    protected string $description = 'Gives a library track matched to the wrong song a song of its own, named after the track and verified so matching never puts it back. Its play history moves with it. Take the library track\'s id from get_song.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'library_track_id' => $schema->integer()->required(),
        ];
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
        $validated = $request->validate(['library_track_id' => ['required', 'integer']]);
        $track = LibraryTrack::query()->find((int) $validated['library_track_id'])
            ?? throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'library track']));
        $call->target('library_track', $track);

        $before = ['song_id' => $track->canonical_track_id];
        $song = app(CanonicalMerger::class)->splitTrack($track, $user);
        $call->changed($before, ['song_id' => $song->id]);

        return $this->result(['song' => $this->songDetail($this->findSong($song->id))]);
    }
}
