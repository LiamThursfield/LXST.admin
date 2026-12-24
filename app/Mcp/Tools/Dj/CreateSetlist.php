<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\SongListKind;
use App\Enums\Dj\SongListVisibility;
use App\Http\Requests\Tenant\Admin\Dj\SetlistStoreRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsSetlistTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\SongList;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class CreateSetlist extends McpTool
{
    use IsSetlistTool;

    protected string $name = 'create_setlist';

    protected string $description = 'Creates an empty setlist, optionally for a gig, then add songs with add_to_setlist. To have songs picked and ordered for you, use build_setlist instead. It\'s private: a person makes it public (for guests to see) in the admin.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->max(255)->required(),
            'gig_id' => $schema->integer()->nullable()->description('The gig it\'s for, from list_gigs'),
            'description' => $schema->string()->max(5000)->nullable(),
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
        $validated = AdminRequest::validate(SetlistStoreRequest::class, [
            'name' => $request->get('name'),
            'gig_id' => $request->get('gig_id'),
            'description' => $request->get('description'),
            'visibility' => SongListVisibility::Private->value,
        ], $user)->validated();

        $setlist = SongList::query()->create([...$validated, 'kind' => SongListKind::Setlist]);
        $call->target('setlist', $setlist);

        $detail = $this->setlistDetail($setlist);
        $call->changed(null, ['name' => $setlist->name, 'gig_id' => $setlist->gig_id]);

        return $this->result(['setlist' => $detail]);
    }
}
