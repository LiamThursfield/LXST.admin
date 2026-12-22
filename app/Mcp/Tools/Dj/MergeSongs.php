<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Api\ApiTokenAbility;
use App\Http\Requests\Tenant\Admin\Dj\CanonicalMergeStoreRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalTrack;
use App\Models\User;
use App\Services\Dj\Matching\CanonicalMerger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
class MergeSongs extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'merge_songs';

    protected string $description = 'Merges one song (the source) into another (the target, which is kept): the source\'s library tracks, and so their plays, count as the target, its tags move across, and the source is deleted. Can\'t be undone, except by splitting each library track off again. Only merge songs you\'ve checked are the same recording (get_song), not a remix or a different version; ask the user when unsure.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'target_id' => $schema->integer()->required()->description('The song to keep: usually the verified one, or the one with the better title'),
            'source_id' => $schema->integer()->required()->description('The song merged into it and deleted'),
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
        $merge = AdminRequest::validate(CanonicalMergeStoreRequest::class, [
            'record' => 'track',
            'target_id' => $request->get('target_id'),
            'source_id' => $request->get('source_id'),
        ], $user);

        $target = $this->findSong($merge->integer('target_id'));
        $source = $this->findSong($merge->integer('source_id'));
        $call->target('song', $target);

        $before = ['merged_from' => null, 'library_tracks_count' => (int) $target->getAttribute('library_tracks_count')];
        $logged = app(CanonicalMerger::class)->mergeTracks($target, $source, $user);

        $target = $this->findSong($target->id);
        $call->changed($before, [
            'merged_from' => "{$logged->source_name} (#{$logged->source_id})",
            'library_tracks_count' => (int) $target->getAttribute('library_tracks_count'),
        ]);

        return $this->result(['song' => $this->songDetail($target)]);
    }
}
