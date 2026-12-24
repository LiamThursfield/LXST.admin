<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Data\Dj\BuiltSet;
use App\Data\Dj\MixingRules;
use App\Data\Dj\SetBrief;
use App\Enums\Dj\KeyRule;
use App\Enums\Dj\SongListKind;
use App\Enums\Dj\SongListVisibility;
use App\Enums\Dj\SongPreference;
use App\Enums\Dj\TagMatch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Admin\Dj\SetlistBuildRequest;
use App\Http\Requests\Tenant\Admin\Dj\SetlistSaveSetRequest;
use App\Http\Resources\Tenant\Admin\Dj\LibraryTrackResource;
use App\Models\Dj\Gig;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\User;
use App\Services\Dj\Mixing\SetBuilder;
use App\Services\Dj\Mixing\SongPicker;
use App\Services\Dj\SongFilterOptions;
use App\Services\Dj\SongLists;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Builds a set that mixes well from songs in the DJ's libraries, on its own or around a setlist's songs
 */
class SetlistBuilderController extends Controller
{
    /** How long a set is when it isn't for a gig */
    protected const int DEFAULT_MINUTES = 60;

    public function show(Request $request, SongFilterOptions $options): Response
    {
        Gate::authorize('create', SongList::class);

        $setlistId = $request->validate(['setlist' => ['nullable', 'integer']])['setlist'] ?? null;
        $setlist = $setlistId === null ? null : SongList::query()->setlists()->with(['items.song.artist'])->findOrFail((int) $setlistId);

        return Inertia::render('admin/dj/setlist/Build', [
            'setlist' => $setlist === null ? null : [
                'id' => $setlist->id,
                'name' => $setlist->name,
                'gig_id' => $setlist->gig_id,
                'url' => route('admin.dj.setlists.show', $setlist),
                'items' => array_values($setlist->items->map(fn (SongListItem $item) => [
                    'id' => $item->id,
                    'song_id' => $item->canonical_track_id,
                    'title' => $item->title(),
                    'artist' => $item->artist(),
                    'type' => $item->type?->value,
                ])->all()),
            ],
            'mixingRules' => $setlist?->mixingRules() ?? new MixingRules,
            'keyRules' => KeyRule::asSelectItems(),
            'preferences' => SongPreference::asSelectItems(),
            'tagMatches' => TagMatch::asSelectItems(),
            'tagCategories' => $options->tags(),
            'playlistLibraries' => $options->playlists(),
            'gigs' => Gig::selectItems(),
            'gigMinutes' => $this->gigMinutes(),
            'defaults' => [
                'minutes' => self::DEFAULT_MINUTES,
                'max_artist_run' => SetBrief::ARTIST_RUN,
            ],
            'limits' => [
                'min_minutes' => SetBrief::MIN_MINUTES,
                'max_minutes' => SetBrief::MAX_MINUTES,
                'max_songs' => SetBrief::MAX_SONGS,
            ],
        ]);
    }

    /**
     * Builds a set without saving it
     */
    public function build(SetlistBuildRequest $request, SongPicker $picker, SetBuilder $builder): JsonResponse
    {
        $candidateIds = $picker->songIds($request->pool($picker));
        $brief = $request->brief($picker, $candidateIds);
        $set = $builder->build($brief);

        return response()->json([
            'songs' => $this->songs($set, $request->mustPlayIds()),
            'mixes' => $set->mixes,
            'length' => $set->length(),
            'matching_count' => count($candidateIds),
            'warnings' => array_values(array_filter([
                $set->isShort ? __('dj.setlists.builder.warnings.short') : null,
                $set->isLong ? __('dj.setlists.builder.warnings.long') : null,
                $brief->maxArtistRun !== null && $set->longestArtistRun > $brief->maxArtistRun
                    ? __('dj.setlists.builder.warnings.artist_run', ['count' => $set->longestArtistRun])
                    : null,
            ])),
        ]);
    }

    /**
     * Saves a built set over the setlist it was built from, or as a new private one. A new one made from
     * a setlist starts as a copy of it, so it has the same do not plays and notes.
     */
    public function store(SetlistSaveSetRequest $request, SongLists $songLists): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $source = $request->setlist()?->load('items');
        $removeItemIds = $request->ids('remove_item_ids');
        $isNew = $request->validated('save_to') === 'new';

        $setlist = DB::transaction(function () use ($request, $songLists, $user, $source, $removeItemIds, $isNew): SongList {
            $setlist = $source;

            if ($isNew || $setlist === null) {
                $setlist = $this->newSetlist($request, $songLists, $source, $user);

                // The copy's songs are in the same order, so each one's place gives its copy
                if ($source !== null) {
                    $copies = $source->items->pluck('id')->combine($setlist->items()->pluck('id'));
                    $removeItemIds = array_values($copies->only($removeItemIds)->map(intval(...))->all());
                }
            }

            $songLists->applySet($setlist, $request->ids('song_ids'), $request->ids('must_play'), $request->mixingRules(), $removeItemIds, $user);

            return $setlist;
        });

        return redirect()->route('admin.dj.setlists.show', $setlist)
            ->with('success', __($isNew ? 'dj.setlists.flash.created' : 'dj.setlists.flash.updated'));
    }

    protected function newSetlist(SetlistSaveSetRequest $request, SongLists $songLists, ?SongList $source, User $user): SongList
    {
        $name = (string) $request->validated('name');
        $gig = $request->validated('gig_id') === null ? null : Gig::query()->whereKey((int) $request->validated('gig_id'))->first();

        if ($source !== null) {
            $copy = $songLists->duplicate($source, $name, $gig, $user);
            $copy->update(['visibility' => SongListVisibility::Private]);

            return $copy;
        }

        return SongList::query()->create([
            'gig_id' => $gig?->id,
            'kind' => SongListKind::Setlist,
            'name' => $name,
            'visibility' => SongListVisibility::Private,
        ]);
    }

    /**
     * @param  list<int>  $mustPlayIds
     * @return list<array<string, mixed>>
     */
    protected function songs(BuiltSet $set, array $mustPlayIds): array
    {
        $startsAt = 0;
        $songs = [];

        foreach ($set->songs as $index => $song) {
            $songs[] = [
                'id' => $song->id,
                'title' => $song->title,
                'artist' => $song->artist?->name,
                'bpm' => $song->bpm === null ? null : (float) $song->bpm,
                'key' => LibraryTrackResource::key($song->key),
                'is_must_play' => in_array($song->id, $mustPlayIds, true),
                'starts_at' => $startsAt,
            ];
            $startsAt += $set->playTimes[$index];
        }

        return $songs;
    }

    /**
     * How long each gig is, for a set to start at
     *
     * @return array<int, int> By ID
     */
    protected function gigMinutes(): array
    {
        return Gig::query()->latest('starts_at')->limit(200)->get(['id', 'starts_at', 'ends_at'])
            ->mapWithKeys(fn (Gig $gig) => [$gig->id => (int) min(SetBrief::MAX_MINUTES, max(
                SetBrief::MIN_MINUTES,
                round($gig->starts_at->diffInMinutes($gig->ends_at)),
            ))])
            ->all();
    }
}
