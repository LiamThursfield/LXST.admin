<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Enums\Dj\CanonicalRecord;
use App\Enums\Dj\MusicalKey;
use App\Enums\Dj\SongTagCategory;
use App\Enums\Dj\SongTagSource;
use App\Http\Controllers\Controller;
use App\Http\Queries\Tenant\Admin\Dj\SongIndexQuery;
use App\Http\Requests\Tenant\Admin\Dj\SongIndexRequest;
use App\Http\Requests\Tenant\Admin\Dj\SongUpdateRequest;
use App\Http\Resources\Tenant\Admin\Dj\CanonicalMergeResource;
use App\Http\Resources\Tenant\Admin\Dj\LibraryTrackResource;
use App\Http\Resources\Tenant\Admin\Dj\SongResource;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalMerge;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\HistoryPlay;
use App\Models\Dj\Library;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\SongList;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Services\Dj\Matching\CanonicalCleaner;
use App\Services\Dj\Matching\SongDeleter;
use App\Services\Dj\Matching\TrackNormaliser;
use App\Services\Dj\Tags\AiTagReview;
use App\Services\Dj\Tags\PlaylistTags;
use App\Services\Dj\Tags\SongTagger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Songs: the canonical tracks that count once across libraries and re-imports
 */
class SongController extends Controller
{
    public function index(SongIndexRequest $request, SongIndexQuery $query, AiTagReview $review): Response
    {
        /** @var array<string, mixed> $filter */
        $filter = $request->validated('filter') ?? [];
        $artistId = $filter['artist_id'] ?? null;

        return Inertia::render('admin/dj/song/Index', [
            'filter' => array_filter($filter, fn (mixed $value) => $value !== null && $value !== ''),
            'sort' => $request->validated('sort') ?? 'title',
            'columns' => [
                ['accessorKey' => 'title', 'header' => __('dj.songs.columns.title')],
                ['accessorKey' => 'bpm', 'header' => __('dj.songs.columns.bpm')],
                ['accessorKey' => 'key', 'header' => __('dj.songs.columns.key')],
                ['accessorKey' => 'duration', 'header' => __('dj.songs.columns.duration')],
                ['accessorKey' => 'tags', 'header' => __('dj.songs.columns.tags')],
                ['accessorKey' => 'library_tracks_count', 'header' => __('dj.songs.columns.sources')],
            ],
            'songs' => SongResource::collection($query->handle($request)),
            'keys' => $this->keyItems(),
            'tagCategories' => $this->tagItems(),
            'tagSources' => SongTagSource::asSelectItems(),
            'playlistLibraries' => $this->playlistItems(),
            'artist' => $artistId === null ? null : CanonicalArtist::query()->whereKey($artistId)->value('name'),
            'removableCount' => CanonicalCleaner::removableTracks(CanonicalTrack::query())->count(),
            // AI tags to check, and the days they can be undone from
            'uncheckedCount' => $review->songsCount(),
            'aiTagDays' => $review->days(),
            'canManage' => $request->user()?->can('update', CanonicalTrack::class) ?? false,
        ]);
    }

    public function show(Request $request, CanonicalTrack $song, SongDeleter $deleter, SongTagger $tagger, PlaylistTags $playlistTags): Response
    {
        Gate::authorize('viewAny', CanonicalTrack::class);

        $song->load(['artist', 'libraryTracks' => fn ($tracks) => $tracks->with(['library', 'artist'])->orderBy('title')]);

        $plays = $deleter->plays($song)->counted();
        $isInLibrary = ! $deleter->canDelete($song);
        $canManage = $request->user()?->can('update', $song) ?? false;

        return Inertia::render('admin/dj/song/Show', [
            'song' => [
                'id' => $song->id,
                'title' => $song->title,
                'artist' => $song->artist === null ? null : [
                    'id' => $song->artist->id,
                    'name' => $song->artist->name,
                    'url' => route('admin.dj.canonical-artists.show', $song->artist),
                    'is_hidden_from_requests' => $song->artist->isHiddenFromRequests(),
                ],
                'bpm' => $song->bpm === null ? null : (float) $song->bpm,
                'duration' => $song->formattedDuration(),
                'key' => LibraryTrackResource::key($song->key),
                'is_verified' => $song->isVerified(),
                'is_in_library' => $isInLibrary,
                'is_hidden_from_requests' => $song->isHiddenFromRequests(),
                // Whether visitors can find it in song request search, after every hiding rule
                'is_requestable' => CanonicalTrack::query()->requestable()->whereKey($song->id)->exists(),
            ],
            'tagCategories' => $this->tagCategories($song, $tagger, $playlistTags, $canManage),
            'libraryTracks' => LibraryTrackResource::collection($song->libraryTracks),
            'playsCount' => (clone $plays)->count(),
            'plays' => (clone $plays)->with(['session', 'track.library'])->latest('played_at')->limit(50)->get()
                ->map(fn (HistoryPlay $play) => [
                    'session' => $play->session->name,
                    'library' => $play->track?->library->name,
                    'played_at' => $play->played_at?->toIso8601String(),
                ]),
            'merges' => CanonicalMergeResource::collection(
                CanonicalMerge::query()
                    ->with('user')
                    ->where('record', CanonicalRecord::Track)
                    ->where(fn (Builder $query) => $query->where('target_id', $song->id)->orWhere('source_id', $song->id))
                    ->latest('id')
                    ->limit(20)
                    ->get()
            ),
            'setlists' => SongList::query()->setlists()
                ->whereHas('items', fn (Builder $items) => $items->where('canonical_track_id', $song->id))
                ->with(['gig', 'items' => fn ($items) => $items->where('canonical_track_id', $song->id)])
                ->orderBy('name')
                ->get()
                ->map(fn (SongList $setlist) => [
                    'id' => $setlist->id,
                    'name' => $setlist->name,
                    'gig' => $setlist->gig?->name,
                    'type' => $setlist->items->first()?->type?->label(),
                    'url' => route('admin.dj.setlists.show', $setlist),
                ]),
            // What deleting it would also delete; null when it can't be deleted
            'deleteCounts' => $canManage && ! $isInLibrary ? $deleter->counts($song) : null,
            'canManage' => $canManage,
        ]);
    }

    /**
     * Corrects the song's details, and verifies it so matching never changes them back
     */
    public function edit(CanonicalTrack $song): Response
    {
        Gate::authorize('update', $song);

        $song->load('artist');

        return Inertia::render('admin/dj/song/Edit', [
            'song' => [
                'id' => $song->id,
                'title' => $song->title,
                'artist' => $song->artist === null ? null : [
                    'id' => $song->artist->id,
                    'name' => $song->artist->name,
                ],
                'bpm' => $song->bpm === null ? null : (float) $song->bpm,
                'duration' => $song->formattedDuration(),
                'key' => LibraryTrackResource::key($song->key),
                'is_verified' => $song->isVerified(),
            ],
            'keys' => $this->keyItems(),
        ]);
    }

    public function update(SongUpdateRequest $request, CanonicalTrack $song, TrackNormaliser $normaliser): RedirectResponse
    {
        $attributes = $request->songAttributes();

        $song->update([
            ...$attributes,
            'match_key' => $normaliser->titleKey((string) $attributes['title']),
            'verified_at' => $song->verified_at ?? now(),
        ]);

        return redirect()->route('admin.dj.songs.show', $song)
            ->with('success', __('dj.songs.flash.updated'));
    }

    /**
     * Deletes a song in no library's latest import, with its plays, setlist places, requests and tags
     */
    public function destroy(CanonicalTrack $song, SongDeleter $deleter): RedirectResponse
    {
        Gate::authorize('update', $song);

        abort_unless($deleter->delete($song), HttpResponse::HTTP_UNPROCESSABLE_ENTITY, __('dj.songs.errors.in_library'));

        return redirect()->route('admin.dj.songs.index')->with('success', __('dj.songs.flash.deleted'));
    }

    /**
     * Deletes songs and artists nothing needs any more (see CanonicalCleaner)
     */
    public function cleanup(CanonicalCleaner $cleaner): RedirectResponse
    {
        Gate::authorize('update', CanonicalTrack::class);

        $counts = $cleaner->run();

        return redirect()->back()->with('success', __('dj.songs.flash.cleaned', $counts));
    }

    /**
     * Playlists to filter by, for each library with any. Those with no tracks are left out.
     *
     * @return list<array{id: int, name: string, playlists: list<array{id: int, name: string, folders: list<string>}>}>
     */
    protected function playlistItems(): array
    {
        $libraries = Library::query()
            ->with(['playlists' => fn ($playlists) => $playlists->whereHas('tracks')->ordered()])
            ->orderBy('name')
            ->get();

        return array_values($libraries
            ->filter(fn (Library $library) => $library->playlists->isNotEmpty())
            ->map(fn (Library $library) => [
                'id' => $library->id,
                'name' => $library->name,
                'playlists' => array_values($library->playlists
                    ->map(fn (LibraryPlaylist $playlist) => ['id' => $playlist->id, 'name' => $playlist->name, 'folders' => $playlist->folders])
                    ->all()),
            ])
            ->all());
    }

    /**
     * Every tag by category, to filter by or add to songs
     *
     * @return list<array{value: string, label: string, is_single: bool, tags: list<array{id: int, name: string, is_hidden: bool}>}>
     */
    protected function tagItems(): array
    {
        $tags = SongTag::query()->ordered()->get();

        return array_map(fn (SongTagCategory $category) => [
            ...$category->toSelectItem(),
            'is_single' => $category->isSingle(),
            'tags' => array_values($tags
                ->filter(fn (SongTag $tag) => $tag->category === $category)
                ->map(fn (SongTag $tag) => ['id' => $tag->id, 'name' => $tag->name, 'is_hidden' => $tag->is_hidden])
                ->all()),
        ], SongTagCategory::cases());
    }

    /**
     * Every tag category, with the song's tags in it and, for those who can change them, the tags
     * to choose from
     *
     * @return list<array{value: string, label: string, is_single: bool, tags: list<array{id: int, name: string, source: string, source_label: string, needs_review: bool, playlists: list<string>}>, options: list<array{id: int, name: string}>}>
     */
    protected function tagCategories(CanonicalTrack $song, SongTagger $tagger, PlaylistTags $playlistTags, bool $canManage): array
    {
        $tags = $tagger->tagsFor($song);
        $playlists = $playlistTags->used([$song->id])->toBase()->get()->groupBy('song_tag_id');
        $options = $canManage ? SongTag::query()->where('is_hidden', false)->ordered()->get() : new Collection;

        return array_map(fn (SongTagCategory $category) => [
            ...$category->toSelectItem(),
            'is_single' => $category->isSingle(),
            'tags' => array_values($tags
                ->filter(fn (SongTagAssignment $row) => $row->tag->category === $category)
                ->map(fn (SongTagAssignment $row) => [
                    'id' => $row->tag->id,
                    'name' => $row->tag->name,
                    'source' => $row->source->value,
                    'source_label' => $row->source->label(),
                    'needs_review' => $row->isAwaitingReview(),
                    // The playlists that gave it the tag
                    'playlists' => $row->source === SongTagSource::Rekordbox
                        ? array_values($playlists->get($row->song_tag_id, collect())->pluck('playlist')->unique()->sort()->all())
                        : [],
                ])
                ->all()),
            'options' => array_values($options
                ->filter(fn (SongTag $tag) => $tag->category === $category)
                ->map(fn (SongTag $tag) => ['id' => $tag->id, 'name' => $tag->name])
                ->all()),
        ], SongTagCategory::cases());
    }

    /**
     * Around the Camelot wheel, minor then major for each number
     *
     * @return list<array{value: string, label: string}>
     */
    protected function keyItems(): array
    {
        return array_values(collect(MusicalKey::cases())
            ->sortBy(fn (MusicalKey $key) => [$key->number(), $key->isMinor() ? 0 : 1])
            ->map(fn (MusicalKey $key) => $key->toSelectItem())
            ->all());
    }
}
