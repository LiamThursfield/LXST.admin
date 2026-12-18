<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class SetHiddenFromRequests extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'set_hidden_from_requests';

    protected string $description = 'Hides songs or artists from song request search, so guests can\'t find or request them (e.g. intros, sound effects or songs the DJ won\'t play), or shows them again. Hiding an artist hides all their songs. They still count in stats.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'record' => $schema->string()->enum(['song', 'artist'])->required(),
            'ids' => $schema->array()->items($schema->integer())->min(1)->max(100)->required(),
            'hidden' => $schema->boolean()->required(),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', CanonicalTrack::class) && $user->can('update', CanonicalTrack::class)
            && $user->can('update', CanonicalArtist::class);
    }

    protected function changesContent(): bool
    {
        return true;
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'record' => ['required', Rule::in(['song', 'artist'])],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct'],
            'hidden' => ['required', 'boolean'],
        ]);
        $model = $validated['record'] === 'artist' ? CanonicalArtist::class : CanonicalTrack::class;
        $hidden = (bool) $validated['hidden'];

        $records = $model::query()->whereKey($validated['ids'])->get();
        $before = ['hidden' => $records->mapWithKeys(fn (CanonicalArtist|CanonicalTrack $record) => [$record->id => $record->isHiddenFromRequests()])->all()];

        $model::query()->whereKey($records->modelKeys())->update(['hidden_from_requests_at' => $hidden ? now() : null]);
        $call->changed($before, ['hidden' => $records->mapWithKeys(fn (CanonicalArtist|CanonicalTrack $record) => [$record->id => $hidden])->all()]);

        return $this->result(['updated' => $records->count(), 'not_found' => array_values(array_diff($validated['ids'], $records->modelKeys()))]);
    }
}
