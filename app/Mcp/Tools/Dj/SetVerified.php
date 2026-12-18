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
class SetVerified extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'set_verified';

    protected string $description = 'Marks songs or artists as checked by a person (verified), so matching, merging suggestions and clean-up never change or delete them, or undoes that so matching can tidy them up again.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'record' => $schema->string()->enum(['song', 'artist'])->required(),
            'ids' => $schema->array()->items($schema->integer())->min(1)->max(100)->required(),
            'verified' => $schema->boolean()->required(),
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
            'verified' => ['required', 'boolean'],
        ]);
        $model = $validated['record'] === 'artist' ? CanonicalArtist::class : CanonicalTrack::class;
        $verified = (bool) $validated['verified'];

        $records = $model::query()->whereKey($validated['ids'])->get();
        $before = ['verified' => $records->mapWithKeys(fn (CanonicalArtist|CanonicalTrack $record) => [$record->id => $record->isVerified()])->all()];

        $model::query()->whereKey($records->modelKeys())->update(['verified_at' => $verified ? now() : null]);
        $call->changed($before, ['verified' => $records->mapWithKeys(fn (CanonicalArtist|CanonicalTrack $record) => [$record->id => $verified])->all()]);

        return $this->result(['updated' => $records->count(), 'not_found' => array_values(array_diff($validated['ids'], $records->modelKeys()))]);
    }
}
