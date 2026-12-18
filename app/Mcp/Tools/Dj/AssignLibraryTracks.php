<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Requests\Tenant\Admin\Dj\LibraryTrackBulkRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryTrack;
use App\Models\User;
use App\Services\Dj\Matching\CanonicalAssigner;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class AssignLibraryTracks extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'assign_library_tracks';

    protected string $description = 'Counts library tracks as one song: an existing one (song_id), or a new one (new_song_title, by the first track\'s artist), e.g. for unmatched tracks or ones matched wrongly. The song is verified, so matching never changes it back. A song left with no tracks is deleted, unless it was verified.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'library_track_ids' => $schema->array()->items($schema->integer())->min(1)->max(100)->required()->description('From search_library_tracks or get_song'),
            'song_id' => $schema->integer()->description('The song to count them as'),
            'new_song_title' => $schema->string()->max(255)->description('A new song\'s title, instead of song_id'),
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
        $bulk = AdminRequest::validate(LibraryTrackBulkRequest::class, [
            'track_ids' => $request->get('library_track_ids'),
            'song_id' => $request->get('song_id'),
            'new_song_title' => $request->get('new_song_title'),
        ], $user, routeName: 'admin.dj.tracks.bulk.assign');

        $tracks = $bulk->tracks();
        $before = ['song_id' => $tracks->mapWithKeys(fn (LibraryTrack $track) => [$track->id => $track->canonical_track_id])->all()];
        $songId = $bulk->validated('song_id');
        $assigner = app(CanonicalAssigner::class);

        $song = $songId !== null
            ? $assigner->assignTracks($tracks, CanonicalTrack::query()->findOrFail((int) $songId), $user)
            : $assigner->assignTracksToNewSong($tracks, $bulk->validated('new_song_title'), $user);

        $call->target('song', $song);
        $call->changed($before, ['song_id' => $tracks->mapWithKeys(fn (LibraryTrack $track) => [$track->id => $song->id])->all()]);

        return $this->result(['song' => $this->songDetail($this->findSong($song->id))]);
    }
}
