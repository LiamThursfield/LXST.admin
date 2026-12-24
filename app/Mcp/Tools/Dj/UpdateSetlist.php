<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Requests\Tenant\Admin\Dj\SetlistUpdateRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsSetlistTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\SongList;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class UpdateSetlist extends McpTool
{
    use IsSetlistTool;

    /** The attributes this tool can change; visibility is left to a person in the admin */
    public const array ATTRIBUTES = ['name', 'gig_id', 'description'];

    protected string $name = 'update_setlist';

    protected string $description = 'Renames a setlist, moves it to another gig (or none), or changes its description or mixing rules (what check_setlist rates its transitions by, and how long each song is played for). Only what you send changes. Whether guests can see it is changed in the admin.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'name' => $schema->string()->max(255),
            'gig_id' => $schema->integer()->nullable(),
            'description' => $schema->string()->max(5000)->nullable(),
            'mixing_rules' => $this->mixingRulesSchema($schema)->description('Rules left out stay as they are'),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', SongList::class) && $user->can('create', SongList::class);
    }

    protected function changesContent(): bool
    {
        return true;
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $setlist = $this->findSetlist((int) $request->get('id'));
        $call->target('setlist', $setlist);

        $before = $this->snapshot($setlist);
        $rules = $request->validate(['mixing_rules' => ['sometimes', 'array']])['mixing_rules'] ?? null;
        $validated = AdminRequest::validate(SetlistUpdateRequest::class, [
            ...Arr::only($before, self::ATTRIBUTES),
            ...Arr::only($request->all(), self::ATTRIBUTES),
            'visibility' => $setlist->visibility->value,
        ], $user, ['setlist' => $setlist])->validated();

        if ($rules !== null) {
            $validated['mixing_rules'] = $this->mixingRulesFrom($rules, $setlist, $user);
        }

        $setlist->update($validated);
        $call->changed($before, $this->snapshot($setlist));

        return $this->result(['setlist' => [
            ...$this->setlistSummary($this->findSetlist($setlist->id)),
            'mixing_rules' => $setlist->mixingRules()->toArray(),
        ]]);
    }

    /**
     * @return array{name: string, gig_id: int|null, description: string|null, mixing_rules: array<string, mixed>}
     */
    protected function snapshot(SongList $setlist): array
    {
        return [
            'name' => $setlist->name,
            'gig_id' => $setlist->gig_id,
            'description' => $setlist->description,
            'mixing_rules' => $setlist->mixingRules()->toArray(),
        ];
    }
}
