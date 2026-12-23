<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Enums\Dj\SongTagCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Admin\Dj\SongTagMergeRequest;
use App\Http\Requests\Tenant\Admin\Dj\SongTagOrderRequest;
use App\Http\Requests\Tenant\Admin\Dj\SongTagStoreRequest;
use App\Http\Requests\Tenant\Admin\Dj\SongTagUpdateRequest;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Services\Dj\Tags\RekordboxNames;
use App\Services\Dj\Tags\SongTagList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The list of tags songs can have, by category
 */
class SongTagController extends Controller
{
    public function index(Request $request, RekordboxNames $names): Response
    {
        Gate::authorize('viewAny', SongTag::class);

        $tags = SongTag::query()
            ->withCount(['assignments as songs_count' => function (Builder $assignments): void {
                /** @var Builder<SongTagAssignment> $assignments */
                $assignments->counted();
            }])
            ->ordered()
            ->get();

        return Inertia::render('admin/dj/song-tag/Index', [
            'categories' => array_map(fn (SongTagCategory $category) => [
                ...$category->toSelectItem(),
                'is_fixed' => $category->isFixed(),
                'tags' => array_values($tags
                    ->filter(fn (SongTag $tag) => $tag->category === $category)
                    ->map(fn (SongTag $tag) => [
                        'id' => $tag->id,
                        'name' => $tag->name,
                        'is_hidden' => $tag->is_hidden,
                        'songs_count' => (int) $tag->getAttribute('songs_count'),
                        'songs_url' => route('admin.dj.songs.index', ['filter' => $category === SongTagCategory::Energy
                            ? ['energy' => [$tag->position]]
                            : ['tags' => [$tag->id]]]),
                    ])
                    ->all()),
            ], SongTagCategory::cases()),
            // The My Tags and genres in the DJ's libraries, with what each means
            'names' => $names->all(),
            // Their playlists, with the tags the DJ has linked each to
            'playlists' => $this->playlists(),
            'canManage' => $request->user()?->can('create', SongTag::class) ?? false,
        ]);
    }

    public function store(SongTagStoreRequest $request, SongTagList $list): RedirectResponse
    {
        $list->add($request->category(), $request->string('name')->trim()->toString());

        return redirect()->back()->with('success', __('dj.song_tags.flash.added'));
    }

    /**
     * Renames the tag, or hides or shows it
     */
    public function update(SongTagUpdateRequest $request, SongTag $songTag, SongTagList $list): RedirectResponse
    {
        $this->abortIfFixed($songTag);

        if ($request->has('name')) {
            $list->rename($songTag, $request->string('name')->trim()->toString());
        }

        if ($request->has('is_hidden')) {
            $list->setHidden($songTag, $request->boolean('is_hidden'));
        }

        return redirect()->back()->with('success', match (true) {
            $request->has('name') => __('dj.song_tags.flash.renamed'),
            $songTag->is_hidden => __('dj.song_tags.flash.hidden', ['name' => $songTag->name]),
            default => __('dj.song_tags.flash.shown', ['name' => $songTag->name]),
        });
    }

    /**
     * Turns the tag into another on every song that has it, and deletes it
     */
    public function merge(SongTagMergeRequest $request, SongTag $songTag, SongTagList $list): RedirectResponse
    {
        $this->abortIfFixed($songTag);

        $into = $request->into();
        $list->merge($songTag, $into);

        return redirect()->back()->with('success', __('dj.song_tags.flash.merged', ['name' => $songTag->name, 'into' => $into->name]));
    }

    /**
     * Puts a category's tags in the order given. The page shows it in place, so there's no message.
     */
    public function reorder(SongTagOrderRequest $request, SongTagList $list): RedirectResponse
    {
        $list->reorder($request->category(), $request->tagIds());

        return redirect()->back();
    }

    /**
     * @return list<array{id: int, name: string, folders: list<string>, library: string, songs_count: int, songs_url: string, tag_ids: list<int>}>
     */
    protected function playlists(): array
    {
        return array_values(LibraryPlaylist::query()
            ->with(['library', 'songTags' => fn ($tags) => $tags->ordered()])
            ->withCount(['tracks as songs_count' => fn (Builder $tracks) => $tracks
                ->whereNull('missing_since')
                ->select(DB::raw('count(distinct canonical_track_id)'))])
            ->ordered()
            ->get()
            ->map(fn (LibraryPlaylist $playlist) => [
                'id' => $playlist->id,
                'name' => $playlist->name,
                'folders' => $playlist->folders,
                'library' => $playlist->library->name,
                'songs_count' => (int) $playlist->getAttribute('songs_count'),
                'songs_url' => route('admin.dj.songs.index', ['filter' => ['playlist' => $playlist->id]]),
                'tag_ids' => array_values($playlist->songTags->map(fn (SongTag $tag): int => $tag->id)->all()),
            ])
            ->all());
    }

    protected function abortIfFixed(SongTag $songTag): void
    {
        abort_if($songTag->category->isFixed(), HttpResponse::HTTP_UNPROCESSABLE_ENTITY, __('dj.song_tags.errors.fixed'));
    }
}
