<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Requests\Tenant\Admin\Dj\MatchDismissalStoreRequest;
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
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class DismissMatch extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'dismiss_match';

    protected string $description = 'Says a suggested pair of songs or artists aren\'t the same (e.g. a remix and the original, or two artists with similar names), so it isn\'t suggested again.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'record' => $schema->string()->enum(['song', 'artist'])->required(),
            'first_id' => $schema->integer()->required(),
            'second_id' => $schema->integer()->required(),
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
        $dismissal = AdminRequest::validate(MatchDismissalStoreRequest::class, [
            'record' => $request->get('record') === 'artist' ? 'artist' : 'track',
            'first_id' => $request->get('first_id'),
            'second_id' => $request->get('second_id'),
        ], $user);

        app(CanonicalMerger::class)->dismiss($dismissal->record(), $dismissal->integer('first_id'), $dismissal->integer('second_id'), $user);

        return $this->result(['dismissed' => true]);
    }
}
