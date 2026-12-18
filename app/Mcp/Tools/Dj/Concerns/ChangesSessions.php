<?php

namespace App\Mcp\Tools\Dj\Concerns;

use App\Http\Requests\Tenant\Admin\Dj\HistoryBulkRequest;
use App\Mcp\Support\AdminRequest;
use App\Models\Dj\HistorySession;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;

/**
 * The tools that change history sessions in bulk, through the admin's own bulk request, so they
 * get its validation and permission check
 */
trait ChangesSessions
{
    protected function sessionIdsSchema(JsonSchema $schema): mixed
    {
        return $schema->array()->items($schema->integer())->min(1)->max(100)->required()
            ->description('History session ids, from list_history_sessions or a suggestion');
    }

    /**
     * Validates the arguments as the admin's bulk action of that route name
     *
     * @param  list<string>  $keys  the arguments the action takes, besides `session_ids`
     */
    protected function bulkRequest(Request $request, User $user, string $routeName, array $keys = []): HistoryBulkRequest
    {
        return AdminRequest::validate(
            HistoryBulkRequest::class,
            Arr::only($request->all(), ['session_ids', ...$keys]),
            $user,
            routeName: $routeName,
        );
    }

    /**
     * Each session's value of the attribute, keyed by session id, for the audit log
     *
     * @param  Collection<int, HistorySession>  $sessions
     * @return array<string, array<int, mixed>>
     */
    protected function snapshot(Collection $sessions, string $attribute): array
    {
        $values = HistorySession::query()->whereKey($sessions->modelKeys())->orderBy('id')->pluck($attribute, 'id')->all();

        return [$attribute => $values];
    }

    /**
     * The sessions as they are now, for the tool's result
     *
     * @param  Collection<int, HistorySession>  $sessions
     * @return list<array<string, mixed>>
     */
    protected function freshSessions(Collection $sessions): array
    {
        return array_values(HistorySession::query()
            ->whereKey($sessions->modelKeys())
            ->with(['gig', 'library'])
            ->withCount('plays')
            ->orderBy('started_at')
            ->get()
            ->map(fn (HistorySession $session) => $this->sessionData($session))
            ->all());
    }
}
