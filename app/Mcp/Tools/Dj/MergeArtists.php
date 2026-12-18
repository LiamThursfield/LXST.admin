<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Api\ApiTokenAbility;
use App\Http\Requests\Tenant\Admin\Dj\CanonicalMergeStoreRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalArtist;
use App\Models\User;
use App\Services\Dj\Matching\CanonicalMerger;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
class MergeArtists extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'merge_artists';

    protected string $description = 'Merges one artist (the source) into another (the target, which is kept): the source\'s library artists and songs move to the target, and the source is deleted. Can\'t be undone. Only merge artists you\'ve checked are the same act (get_artist); ask the user when unsure.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'target_id' => $schema->integer()->required()->description('The artist to keep: usually the verified one, or the one with the right spelling'),
            'source_id' => $schema->integer()->required()->description('The artist merged into it and deleted'),
        ];
    }

    public function ability(): ApiTokenAbility
    {
        return ApiTokenAbility::McpDjMerge;
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', CanonicalArtist::class) && $user->can('update', CanonicalArtist::class);
    }

    protected function changesContent(): bool
    {
        return true;
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $merge = AdminRequest::validate(CanonicalMergeStoreRequest::class, [
            'record' => 'artist',
            'target_id' => $request->get('target_id'),
            'source_id' => $request->get('source_id'),
        ], $user);

        $target = $this->findArtist($merge->integer('target_id'));
        $source = $this->findArtist($merge->integer('source_id'));
        $call->target('artist', $target);

        $before = ['merged_from' => null, 'library_artists_count' => (int) $target->getAttribute('library_artists_count')];
        $logged = app(CanonicalMerger::class)->mergeArtists($target, $source, $user);

        $target = $this->findArtist($target->id);
        $call->changed($before, [
            'merged_from' => "{$logged->source_name} (#{$logged->source_id})",
            'library_artists_count' => (int) $target->getAttribute('library_artists_count'),
        ]);

        return $this->result(['artist' => $this->artistSummary($target)]);
    }
}
