<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Data\Dj\BuiltSet;
use App\Data\Dj\Mix;
use App\Data\Dj\MixingRules;
use App\Data\Dj\NextSongSuggestions;
use App\Data\Dj\SetBrief;
use App\Enums\Dj\KeyRule;
use App\Enums\Dj\ReplyOrder;
use App\Enums\Dj\SetlistBuilderType;
use App\Enums\Dj\SetlistSongType;
use App\Enums\Dj\SongListKind;
use App\Enums\Dj\SongListVisibility;
use App\Enums\Dj\SongPreference;
use App\Enums\Dj\TagMatch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Admin\Dj\SetlistBuildRequest;
use App\Http\Requests\Tenant\Admin\Dj\SetlistNextSongRequest;
use App\Http\Requests\Tenant\Admin\Dj\SetlistSaveSetRequest;
use App\Http\Resources\Tenant\Admin\Dj\LibraryTrackResource;
use App\Http\Resources\Tenant\Admin\Dj\SongResource;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\User;
use App\Services\Dj\Mixing\NextSongs;
use App\Services\Dj\Mixing\SetBuilder;
use App\Services\Dj\Mixing\Shortlist;
use App\Services\Dj\Mixing\SongPicker;
use App\Services\Dj\SongCopies;
use App\Services\Dj\SongFilterOptions;
use App\Services\Dj\SongLists;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Builds a set that mixes well from songs in the DJ's libraries, on its own or around a setlist's songs
 */
class SetlistBuilderController extends Controller
{
    public function __construct(protected SongCopies $copies) {}

    /** How long a set is when it isn't for a gig */
    protected const int DEFAULT_MINUTES = 60;

    public function show(Request $request, SongFilterOptions $options): Response
    {
        Gate::authorize('create', SongList::class);

        $setlistId = $request->validate(['setlist' => ['nullable', 'integer']])['setlist'] ?? null;
        $setlist = $setlistId === null ? null : SongList::query()->setlists()->with(['items.song.artist'])->findOrFail((int) $setlistId);

        // From a link to one way of building, e.g. ?type=ai
        $type = $request->query('type');
        // Carrying on a setlist song by song comes later (#331)
        $types = array_values(array_filter(
            SetlistBuilderType::cases(),
            fn (SetlistBuilderType $type) => $setlist === null || $type !== SetlistBuilderType::SongBySong,
        ));
        $chosenType = is_string($type) ? SetlistBuilderType::tryFrom($type) : null;

        return Inertia::render('admin/dj/setlist/Build', [
            'type' => in_array($chosenType, $types, true) ? $chosenType : null,
            'types' => array_map(fn (SetlistBuilderType $type) => $type->toSelectItem(), $types),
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
                'suggestions' => NextSongs::DEFAULT_COUNT,
            ],
            'suggestionCounts' => NextSongs::COUNTS,
            'limits' => [
                'min_minutes' => SetBrief::MIN_MINUTES,
                'max_minutes' => SetBrief::MAX_MINUTES,
                'max_songs' => SetBrief::MAX_SONGS,
            ],
        ]);
    }

    /**
     * Songs written out for an AI that can't see the library to pick from. The must plays and the
     * setlist's maybes are always there.
     */
    public function shortlist(SetlistBuildRequest $request, SongPicker $picker, Shortlist $shortlist): JsonResponse
    {
        $poolIds = $picker->songIds($request->pool($picker));
        $brief = $request->brief($picker, []);
        $wanted = array_filter([$brief->start, ...$brief->mustPlay, ...$brief->favourites, $brief->end]);
        $wantedIds = array_map(fn (CanonicalTrack $song) => $song->id, array_values($wanted));
        $songs = $picker->songs(array_slice(array_values(array_unique([...$wantedIds, ...$poolIds])), 0, max($shortlist->size($brief), count($wantedIds))));

        if ($songs === []) {
            throw ValidationException::withMessages(['shortlist' => __('dj.setlists.builder.errors.no_songs')]);
        }

        (new Collection($songs))->load(['tagAssignments.tag', 'libraryTracks']);

        return response()->json([
            'list' => $shortlist->write($songs),
            'count' => count($songs),
            'songs_needed' => $shortlist->songsNeeded($brief),
        ]);
    }

    /**
     * Builds a set without saving it, from the library or from the songs an AI picked
     */
    public function build(SetlistBuildRequest $request, SongPicker $picker, SetBuilder $builder, Shortlist $shortlist): JsonResponse
    {
        if ($request->reply() !== '') {
            return $this->buildFromReply($request, $picker, $builder, $shortlist);
        }

        $candidateIds = $picker->songIds($request->pool($picker));
        $brief = $request->brief($picker, $candidateIds);
        $set = $builder->build($brief);

        /** @var list<string|null> $warnings */
        $warnings = [
            $set->isShort ? __('dj.setlists.builder.warnings.short') : null,
            $set->isLong ? __('dj.setlists.builder.warnings.long') : null,
        ];

        return $this->builtSet($request, $brief, $set, count($candidateIds), $warnings, $request->validated('copies') ?? []);
    }

    /**
     * A set being built song by song, and suggestions for its next song. Nothing is saved.
     */
    public function next(SetlistNextSongRequest $request, SongPicker $picker, SetBuilder $builder, NextSongs $nextSongs): JsonResponse
    {
        $songs = $picker->songs($request->songIds());
        $options = $request->brief($picker, []);
        $set = $builder->inOrder(new SetBrief(rules: $options->rules, minutes: $options->minutes, songs: $options->songs, maxArtistRun: $options->maxArtistRun), $songs);

        $suggested = count($songs) < SetBrief::MAX_SONGS
            ? $nextSongs->suggest($songs, $request->pool($picker), $options->rules, $options->maxArtistRun, (int) $request->validated('suggestions'), $request->seenIds())
            : new NextSongSuggestions;
        (new Collection($suggested->songs))->load('tagAssignments.tag');

        $mustPlayIds = $this->handPickedType() === SetlistSongType::MustPlay ? $request->songIds() : [];

        return response()->json([
            'set' => $this->setData($set, $mustPlayIds, count($songs)),
            'suggestions' => array_map(fn (CanonicalTrack $song, ?Mix $mix) => [
                'id' => $song->id,
                'title' => $song->title,
                'artist' => $song->artist?->name,
                'bpm' => (float) $song->bpm > 0 ? (float) $song->bpm : null,
                'key' => LibraryTrackResource::key($song->key),
                'tags' => SongResource::tags($song),
                // How the last song mixes into it
                'mix' => $mix,
            ], $suggested->songs, $suggested->mixes),
            'mixing_count' => $suggested->mixingCount,
        ]);
    }

    /**
     * What songs picked one by one are saved as on a setlist. The page and the save go by what the set
     * says about each song, so this is the only place it's decided.
     */
    protected function handPickedType(): SetlistSongType
    {
        return SetlistSongType::MustPlay;
    }

    /**
     * Only the AI's songs and the must plays are used, even when that leaves the set short
     */
    protected function buildFromReply(SetlistBuildRequest $request, SongPicker $picker, SetBuilder $builder, Shortlist $shortlist): JsonResponse
    {
        $reply = $shortlist->read($request->reply());
        $isKeptInOrder = $request->replyOrder() === ReplyOrder::Reply;
        $picks = $picker->songs(array_values(array_diff($reply->songIds, $request->doNotPlays())));

        if ($picks === []) {
            throw ValidationException::withMessages(['reply' => __('dj.setlists.builder.errors.empty_reply')]);
        }

        if (count($picks) > SetBrief::MAX_SONGS) {
            throw ValidationException::withMessages(['reply' => __('dj.setlists.builder.errors.long_reply', ['max' => SetBrief::MAX_SONGS])]);
        }

        $brief = $request->briefFromPicks($picker, $picks);
        $set = $isKeptInOrder ? $builder->inOrder($brief, $picks) : $builder->build($brief);
        $inSet = array_map(fn (CanonicalTrack $song) => $song->id, $set->songs);
        $leftOut = array_filter($picks, fn (CanonicalTrack $song) => ! in_array($song->id, $inSet, true));

        /** @var list<string|null> $warnings */
        $warnings = [
            $reply->unread === [] ? null : __('dj.setlists.builder.warnings.unread', ['lines' => implode('; ', array_slice($reply->unread, 0, 10))]),
            $set->isShort ? __('dj.setlists.builder.warnings.reply_short', ['length' => $this->lengthAskedFor($brief)]) : null,
            $isKeptInOrder && $this->isOver($brief, $set) ? __('dj.setlists.builder.warnings.reply_long', ['length' => $this->lengthAskedFor($brief)]) : null,
            $leftOut === [] ? null : trans_choice('dj.setlists.builder.warnings.left_out', count($leftOut), [
                'songs' => implode(', ', array_map(fn (CanonicalTrack $song) => $song->title, $leftOut)),
            ]),
        ];

        return $this->builtSet($request, $brief, $set, count($picks), $warnings, $reply->copies);
    }

    /**
     * @param  int  $matchingCount  How many songs it was picked from
     * @param  list<string|null>  $warnings
     * @param  array<int, int>  $copies  The library track chosen for a song, by song ID
     */
    protected function builtSet(SetlistBuildRequest $request, SetBrief $brief, BuiltSet $set, int $matchingCount, array $warnings, array $copies): JsonResponse
    {
        return response()->json($this->setData($set, $request->mustPlayIds(), $matchingCount, $request->reply() !== '', [
            ...$warnings,
            $brief->maxArtistRun !== null && $set->longestArtistRun > $brief->maxArtistRun
                ? (string) __('dj.setlists.builder.warnings.artist_run', ['count' => $set->longestArtistRun])
                : null,
        ], $copies));
    }

    /**
     * @param  list<int>  $mustPlayIds
     * @param  int  $matchingCount  How many songs it was picked from
     * @param  list<string|null>  $warnings
     * @param  array<int, int>  $copies  The library track chosen for a song, by song ID
     * @return array<string, mixed>
     */
    protected function setData(BuiltSet $set, array $mustPlayIds, int $matchingCount, bool $isFromReply = false, array $warnings = [], array $copies = []): array
    {
        return [
            'songs' => $this->songs($set, $mustPlayIds, $this->copies->valid($copies)),
            'mixes' => $set->mixes,
            'length' => $set->length(),
            'matching_count' => $matchingCount,
            'is_from_reply' => $isFromReply,
            'is_short' => $set->isShort,
            'warnings' => array_values(array_filter($warnings)),
        ];
    }

    protected function lengthAskedFor(SetBrief $brief): string
    {
        return $brief->minutes === null
            ? trans_choice('dj.setlists.builder.length.songs', (int) $brief->songs)
            : trans_choice('dj.setlists.builder.length.minutes', $brief->minutes);
    }

    /**
     * Whether the set runs over by more than half a song
     */
    protected function isOver(SetBrief $brief, BuiltSet $set): bool
    {
        return $brief->minutes === null
            ? count($set->songs) > (int) $brief->songs
            : $set->length() - $brief->minutes * 60 > $set->length() / count($set->songs) / 2;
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
        $trackIds = array_map(fn (LibraryTrack $track) => $track->id, $this->copies->valid($request->validated('copies') ?? []));

        $setlist = DB::transaction(function () use ($request, $songLists, $user, $source, $removeItemIds, $isNew, $trackIds): SongList {
            $setlist = $source;

            if ($isNew || $setlist === null) {
                $setlist = $this->newSetlist($request, $songLists, $source, $user);

                // The copy's songs are in the same order, so each one's place gives its copy
                if ($source !== null) {
                    $copies = $source->items->pluck('id')->combine($setlist->items()->pluck('id'));
                    $removeItemIds = array_values($copies->only($removeItemIds)->map(intval(...))->all());
                }
            }

            $songLists->applySet($setlist, $request->ids('song_ids'), $request->ids('must_play'), $request->mixingRules(), $removeItemIds, $user, $trackIds);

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
     * @param  array<int, LibraryTrack>  $copies  The one chosen for a song, by song ID
     * @return list<array<string, mixed>>
     */
    protected function songs(BuiltSet $set, array $mustPlayIds, array $copies): array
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
                // The one chosen, if any
                'copy' => isset($copies[$song->id]) ? $this->copies->describe($copies[$song->id]) : null,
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
