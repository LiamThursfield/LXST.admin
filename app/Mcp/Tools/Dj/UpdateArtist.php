<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Requests\Tenant\Admin\Dj\CanonicalArtistUpdateRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalArtist;
use App\Models\User;
use App\Services\Dj\Matching\TrackNormaliser;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class UpdateArtist extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'update_artist';

    protected string $description = 'Renames an artist, e.g. to the spelling and casing the artist uses. Saving verifies the artist, so matching never changes it back.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'name' => $schema->string()->max(255)->required(),
        ];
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
        $artist = $this->findArtist((int) $request->get('id'));
        $call->target('artist', $artist);

        $before = ['name' => $artist->name, 'is_verified' => $artist->isVerified()];
        /** @var string $name */
        $name = AdminRequest::validate(CanonicalArtistUpdateRequest::class, ['name' => $request->get('name')], $user, ['canonicalArtist' => $artist])->validated('name');

        $artist->update([
            'name' => $name,
            'match_key' => app(TrackNormaliser::class)->artistKey($name),
            'verified_at' => $artist->verified_at ?? now(),
        ]);

        $call->changed($before, ['name' => $artist->name, 'is_verified' => $artist->isVerified()]);

        return $this->result(['artist' => $this->artistSummary($this->findArtist($artist->id))]);
    }
}
