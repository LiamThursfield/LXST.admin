<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Requests\Tenant\Admin\Dj\GigPlayStoreRequest;
use App\Http\Resources\Tenant\Admin\Dj\PlayedTrackResource;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Support\ToolRefused;
use App\Mcp\Tools\Dj\Concerns\IsHistoryTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\User;
use App\Services\Dj\HistoryLinker;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class AddManualPlay extends McpTool
{
    use IsHistoryTool;

    protected string $name = 'add_manual_play';

    protected string $description = 'Adds a song to what a gig played, by hand, e.g. for a gig played on other gear with no Rekordbox history. It counts in stats like an imported play.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'gig_id' => $schema->integer()->required(),
            'song_id' => $schema->integer()->required()->description('A song from the library'),
            'played_at' => $schema->string()->required()->description('When, on the gig\'s clock: Y-m-d\'T\'H:i, e.g. 2026-08-01T22:30'),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', Gig::class) && $user->can('create', Gig::class);
    }

    protected function changesContent(): bool
    {
        return true;
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $gig = Gig::query()->find((int) $request->get('gig_id')) ?? throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'gig']));
        $call->target('gig', $gig);

        $validated = AdminRequest::validate(GigPlayStoreRequest::class, [
            'canonical_track_id' => $request->get('song_id'),
            'played_at' => $request->get('played_at'),
        ], $user, ['gig' => $gig]);

        $song = CanonicalTrack::query()->findOrFail((int) $validated->validated('canonical_track_id'));
        $play = app(HistoryLinker::class)->addManualPlay($gig, $song, $validated->playedAt($gig));
        $play->load(['session', 'song.artist', 'track.artist', 'track.canonicalTrack']);
        $call->changed(null, ['play_id' => $play->id, 'song' => $song->title]);

        return $this->result(['play' => (new PlayedTrackResource($play))->resolve()]);
    }
}
