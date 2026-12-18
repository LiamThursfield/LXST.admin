<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Requests\Tenant\Admin\Dj\SongUpdateRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalTrack;
use App\Models\User;
use App\Services\Dj\Matching\TrackNormaliser;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class UpdateSong extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'update_song';

    protected string $description = 'Corrects a song\'s title, artist, BPM, key or length, e.g. tidying the casing or "feat." of a title. Only what you send changes. Saving verifies the song, so matching never changes it back; send only the details you\'re sure of.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'title' => $schema->string()->max(255),
            'artist_id' => $schema->integer()->nullable()->description('The song\'s artist, from search_artists'),
            'bpm' => $schema->number()->nullable(),
            'key' => $schema->string()->nullable()->description('Camelot notation, e.g. "8A"'),
            'duration' => $schema->string()->nullable()->description('Minutes and seconds, e.g. "3:45"'),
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
        $song = $this->findSong((int) $request->get('id'));
        $call->target('song', $song);

        $before = $this->snapshot($song);
        $sent = $request->all();
        $input = [
            'title' => array_key_exists('title', $sent) ? $sent['title'] : $song->title,
            'canonical_artist_id' => array_key_exists('artist_id', $sent) ? $sent['artist_id'] : $song->canonical_artist_id,
            'bpm' => array_key_exists('bpm', $sent) ? $sent['bpm'] : $before['bpm'],
            'key' => array_key_exists('key', $sent) ? $sent['key'] : $before['key'],
            'duration' => array_key_exists('duration', $sent) ? $sent['duration'] : $before['duration'],
        ];

        $attributes = AdminRequest::validate(SongUpdateRequest::class, $input, $user, ['song' => $song])->songAttributes();

        $song->update([
            ...$attributes,
            'match_key' => app(TrackNormaliser::class)->titleKey((string) $attributes['title']),
            'verified_at' => $song->verified_at ?? now(),
        ]);

        $song = $this->findSong($song->id);
        $call->changed($before, $this->snapshot($song));

        return $this->result(['song' => $this->songDetail($song)]);
    }

    /**
     * @return array{title: string, artist_id: int|null, bpm: float|null, key: string|null, duration: string|null, is_verified: bool}
     */
    protected function snapshot(CanonicalTrack $song): array
    {
        return [
            'title' => $song->title,
            'artist_id' => $song->canonical_artist_id,
            'bpm' => $song->bpm === null ? null : (float) $song->bpm,
            'key' => $song->key?->value,
            'duration' => $song->formattedDuration(),
            'is_verified' => $song->isVerified(),
        ];
    }
}
