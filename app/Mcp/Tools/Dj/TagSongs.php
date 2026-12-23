<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\SongTagSource;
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
class TagSongs extends McpTool
{
    use IsTaggingTool;

    protected string $name = 'tag_songs';

    protected string $description = 'Adds tags to up to 100 songs, marked as from AI for the DJ to check. They add to the tags a song has, except energy, which replaces the last level from AI. Names not on list_song_tags are refused with the closest ones (unknown_tags), while the rest are saved: only send those again. Tags the DJ has taken off a song, and categories they\'ve tagged by hand, are left as they are (kept_by_dj).';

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
        $kept = [];
        $tagged = 0;

        DB::transaction(function () use ($sent, $songs, $lookup, $tagger, &$unknown, &$kept, &$tagged): void {
            foreach ($sent as $songTags) {
                $song = $songs->get((int) $songTags['id']);

                if ($song === null) {
                    continue;
                }

                $added = 0;

                foreach ($this->tagsSent($songTags, $lookup, $unknown) as $tag) {
                    if ($tagger->add($song, $tag, SongTagSource::Ai)) {
                        $added++;
                    } else {
                        $kept[] = ['song_id' => $song->id, 'category' => $tag->category->value, 'name' => $tag->name];
                    }
                }

                $tagged += $added > 0 ? 1 : 0;
            }
        });

        $call->changed($before, $this->tagNames($songs));

        return $this->result([
            'tagged' => $tagged,
            'unknown_tags' => array_values($unknown),
            'kept_by_dj' => $kept,
            'not_found' => array_values(array_diff(array_column($sent, 'id'), $songs->modelKeys())),
        ]);
    }
}
