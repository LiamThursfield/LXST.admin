<?php

namespace App\Mcp\Tools\Dj;

use App\Http\Requests\Tenant\Admin\Dj\LibraryArtistBulkRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\LibraryArtist;
use App\Models\User;
use App\Services\Dj\Matching\CanonicalAssigner;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class AssignLibraryArtists extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'assign_library_artists';

    protected string $description = 'Counts library artists as one artist: an existing one (artist_id), or a new one (new_artist_name). Songs only these library artists\' tracks are counted as move with them. The artist is verified, so matching never changes it back. An artist left with nothing is deleted, unless it was verified.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'library_artist_ids' => $schema->array()->items($schema->integer())->min(1)->max(100)->required()->description('From search_library_artists or get_artist'),
            'artist_id' => $schema->integer()->description('The artist to count them as'),
            'new_artist_name' => $schema->string()->max(255)->description('A new artist\'s name, instead of artist_id'),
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
        $bulk = AdminRequest::validate(LibraryArtistBulkRequest::class, [
            'artist_ids' => $request->get('library_artist_ids'),
            'canonical_artist_id' => $request->get('artist_id'),
            'new_artist_name' => $request->get('new_artist_name'),
        ], $user, routeName: 'admin.dj.artists.bulk.assign');

        $libraryArtists = $bulk->artists();
        $before = ['artist_id' => $libraryArtists->mapWithKeys(fn (LibraryArtist $artist) => [$artist->id => $artist->canonical_artist_id])->all()];
        $artistId = $bulk->validated('canonical_artist_id');
        $assigner = app(CanonicalAssigner::class);

        $artist = $artistId !== null
            ? $assigner->assignArtists($libraryArtists, CanonicalArtist::query()->findOrFail((int) $artistId), $user)
            : $assigner->assignArtistsToNewArtist($libraryArtists, $bulk->validated('new_artist_name'), $user);

        $call->target('artist', $artist);
        $call->changed($before, ['artist_id' => $libraryArtists->mapWithKeys(fn (LibraryArtist $libraryArtist) => [$libraryArtist->id => $artist->id])->all()]);

        return $this->result(['artist' => $this->artistSummary($this->findArtist($artist->id))]);
    }
}
