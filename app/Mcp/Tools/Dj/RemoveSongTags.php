<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsTaggingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalTrack;
use App\Models\User;
use App\Services\Dj\Tags\SongTagger;
use App\Services\Dj\Tags\SongTagLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class RemoveSongTags extends McpTool
{
    use IsTaggingTool;

    protected string $name = 'remove_song_tags';

    protected string $description = 'Takes tags added by AI off up to 100 songs, e.g. to correct a mistake. A song sent with only its id loses every AI tag. Tags from the DJ or Rekordbox, and AI ones the DJ has accepted, stay.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'songs' => $schema->array()->items($schema->object($this->songTagsSchema($schema)))->min(1)->max(100)->required(),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('update', CanonicalTrack::class);
    }

    protected function changesContent(): bool
    {
        return true;
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        /** @var list<array<string, mixed>> $sent */
        $sent = $request->validate($this->songTagsRules())['songs'];
        $songs = CanonicalTrack::query()->whereKey(array_column($sent, 'id'))->get()->keyBy('id');
        $lookup = new SongTagLookup;
        $tagger = app(SongTagger::class);
        $before = $this->tagNames($songs);
        $unknown = [];
        $removed = 0;

        DB::transaction(function () use ($sent, $songs, $lookup, $tagger, &$unknown, &$removed): void {
            foreach ($sent as $songTags) {
                $song = $songs->get((int) $songTags['id']);

                if ($song === null) {
                    continue;
                }

                // Hidden ones can still be on songs
                $removed += $tagger->removeFromAi($song, array_keys($songTags) === ['id'] ? null : $this->tagsSent($songTags, $lookup, $unknown, allowHidden: true));
            }
        });

        $call->changed($before, $this->tagNames($songs));

        return $this->result([
            'removed' => $removed,
            'unknown_tags' => array_values($unknown),
            'not_found' => array_values(array_diff(array_column($sent, 'id'), $songs->modelKeys())),
        ]);
    }
}
