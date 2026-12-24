<?php

namespace App\Mcp\Tools\Dj;

use App\Data\Dj\BuiltSet;
use App\Data\Dj\SetBrief;
use App\Enums\Dj\SongListKind;
use App\Enums\Dj\SongListVisibility;
use App\Enums\Dj\TransitionRating;
use App\Http\Requests\Tenant\Admin\Dj\SetlistStoreRequest;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolCall;
use App\Mcp\Support\ToolRefused;
use App\Mcp\Tools\Dj\Concerns\IsSetlistTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongList;
use App\Models\User;
use App\Services\Dj\Matching\ArtistCredits;
use App\Services\Dj\Mixing\SetBuilder;
use App\Services\Dj\Mixing\SongPicker;
use App\Services\Dj\SongCopies;
use App\Services\Dj\SongLists;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

class BuildSetlist extends McpTool
{
    use IsSetlistTool;

    protected string $name = 'build_setlist';

    protected string $description = 'Picks and orders songs into a set that mixes well by BPM and key. Give it the songs that must be in it, optionally the ones it starts and ends with, and plenty of candidates that suit the brief (3 or more for each one needed), best first. Or give it artists, for a set of only their songs, e.g. all J. Cole. It fills the time or number of songs you ask for, counting only how much of each song is played. Without save_as nothing is saved, so you can try different candidates or mixing rules; with it, the set is saved as a new private setlist.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'candidates' => $schema->array()->items($schema->integer())->max(SongPicker::MAX_CANDIDATES)->description('Song ids from search_songs to pick from, best first'),
            'artists' => $schema->array()->items($schema->string()->max(255))->max(10)->description('Artist names, e.g. ["J. Cole"]: all their songs become candidates, with collaborations, most played first. Leave out candidates for a set of only them.'),
            'max_same_artist_in_a_row' => $schema->integer()->min(1)->max(SetBrief::MAX_SONGS)->nullable()->description('How many songs in a row can be by the same artist, collaborations included. '.SetBrief::ARTIST_RUN.' unless sent, or no limit when artists is sent. Send more when the DJ wants a longer run of an artist, 1 for never back to back, or null for no limit.'),
            'must_play' => $schema->array()->items($schema->integer())->max(SetBrief::MAX_SONGS)->description('Song ids that are always in the set, wherever they fit best'),
            'copies' => $schema->array()->items($schema->object([
                'song_id' => $schema->integer()->required(),
                'library_track_id' => $schema->integer()->required(),
            ]))->max(SongPicker::MAX_CANDIDATES)->description('Which copy to use of songs that have several, from their copies in search_songs. It\'s saved with the set, for exporting to Rekordbox. Others use the most played.'),
            'start_song_id' => $schema->integer()->description('The song it starts with'),
            'end_song_id' => $schema->integer()->description('The song it ends with'),
            'minutes' => $schema->integer()->min(SetBrief::MIN_MINUTES)->max(SetBrief::MAX_MINUTES)->description('How long the set is. Give this or song_count.'),
            'song_count' => $schema->integer()->min(2)->max(SetBrief::MAX_SONGS),
            'mixing_rules' => $this->mixingRulesSchema($schema)->description('Rules left out use the defaults: fuzzy keys, preferred but not required, no key shift, up to 6% BPM change, half and double time allowed, 65% of each song played'),
            'exclude_song_ids' => $schema->array()->items($schema->integer())->max(1000)->description('Songs never to pick from the candidates'),
            'exclude_gig_ids' => $schema->array()->items($schema->integer())->max(20)->description('Never pick what these gigs played, e.g. the last one at the same venue. Only when the DJ asks: repeats are fine otherwise. Must plays stay.'),
            'save_as' => $schema->object([
                'name' => $schema->string()->max(255)->required(),
                'gig_id' => $schema->integer()->nullable()->description('The gig it\'s for, from list_gigs'),
                'description' => $schema->string()->max(5000)->nullable(),
            ])->description('Saves the set as a new private setlist'),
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
        $validated = $request->validate([
            'candidates' => ['sometimes', 'array', 'list', 'max:'.SongPicker::MAX_CANDIDATES],
            'candidates.*' => ['integer'],
            'artists' => ['sometimes', 'array', 'list', 'max:10'],
            'artists.*' => ['required', 'string', 'max:255'],
            'max_same_artist_in_a_row' => ['sometimes', 'nullable', 'integer', 'between:1,'.SetBrief::MAX_SONGS],
            'must_play' => ['sometimes', 'array', 'list', 'max:'.SetBrief::MAX_SONGS],
            'must_play.*' => ['integer'],
            'copies' => ['sometimes', 'array', 'list', 'max:'.SongPicker::MAX_CANDIDATES],
            'copies.*.song_id' => ['required', 'integer', 'distinct'],
            'copies.*.library_track_id' => ['required', 'integer'],
            'start_song_id' => ['nullable', 'integer'],
            'end_song_id' => ['nullable', 'integer', 'different:start_song_id'],
            'minutes' => ['nullable', 'required_without:song_count', 'prohibits:song_count', 'integer', 'between:'.SetBrief::MIN_MINUTES.','.SetBrief::MAX_MINUTES],
            'song_count' => ['nullable', 'integer', 'between:2,'.SetBrief::MAX_SONGS],
            'mixing_rules' => ['sometimes', 'array'],
            'exclude_song_ids' => ['sometimes', 'array', 'list', 'max:1000'],
            'exclude_song_ids.*' => ['integer'],
            'exclude_gig_ids' => ['sometimes', 'array', 'list', 'max:20'],
            'exclude_gig_ids.*' => ['integer', Rule::exists(Gig::class, 'id')],
            'save_as' => ['sometimes', 'array'],
        ]);
        $saveAs = isset($validated['save_as']) ? AdminRequest::validate(SetlistStoreRequest::class, [
            ...Arr::only($validated['save_as'], ['name', 'gig_id', 'description']),
            'visibility' => SongListVisibility::Private->value,
        ], $user)->validated() : null;

        $rules = $this->mixingRulesFrom($validated['mixing_rules'] ?? [], new SongList(['kind' => SongListKind::Setlist]), $user);
        $excluded = [...$validated['exclude_song_ids'] ?? [], ...app(SongPicker::class)->playedAt(array_values($validated['exclude_gig_ids'] ?? []))];
        $artists = array_values($validated['artists'] ?? []);
        $candidateIds = array_slice(array_values(array_diff([...$validated['candidates'] ?? [], ...$this->songsBy($artists)], $excluded)), 0, SongPicker::MAX_CANDIDATES);
        $maxArtistRun = array_key_exists('max_same_artist_in_a_row', $validated)
            ? $validated['max_same_artist_in_a_row']
            : ($artists === [] ? SetBrief::ARTIST_RUN : null);
        $mustPlayIds = $validated['must_play'] ?? [];
        $startId = $validated['start_song_id'] ?? null;
        $endId = $validated['end_song_id'] ?? null;
        $copies = $this->copies($validated['copies'] ?? []);
        $songs = $this->songs(array_values(array_filter([...$candidateIds, ...$mustPlayIds, $startId, $endId])));

        $brief = new SetBrief(
            rules: $rules,
            mustPlay: array_map(fn ($id) => $songs[(int) $id], array_values($mustPlayIds)),
            candidates: array_map(fn ($id) => $songs[(int) $id], $candidateIds),
            start: $startId === null ? null : $songs[(int) $startId],
            end: $endId === null ? null : $songs[(int) $endId],
            minutes: isset($validated['minutes']) ? (int) $validated['minutes'] : null,
            songs: isset($validated['song_count']) ? (int) $validated['song_count'] : null,
            maxArtistRun: $maxArtistRun === null ? null : (int) $maxArtistRun,
        );
        $set = app(SetBuilder::class)->build($brief);
        $setlist = null;

        if ($saveAs !== null) {
            $gig = isset($saveAs['gig_id']) ? Gig::query()->find((int) $saveAs['gig_id']) : null;
            $setlist = app(SongLists::class)->saveSet($set, $saveAs['name'], $rules, $gig, $saveAs['description'] ?? null, $user, $copies);
            $call->target('setlist', $setlist);
            $call->changed(null, ['name' => $setlist->name, 'gig_id' => $setlist->gig_id, 'songs' => count($set->songs)]);
        }

        return $this->result([
            'saved_as' => $setlist === null ? null : $this->setlistSummary($this->findSetlist($setlist->id)),
            'mixing_rules' => $rules->toArray(),
            'length_minutes' => round($set->length() / 60, 1),
            'song_count' => count($set->songs),
            'warnings' => array_values(array_filter([
                $set->isShort ? __('mcp.build_setlist.short') : null,
                $set->isLong ? __('mcp.build_setlist.long') : null,
                $maxArtistRun !== null && $set->longestArtistRun > $maxArtistRun ? __('mcp.build_setlist.artist_run', ['count' => $set->longestArtistRun]) : null,
            ])),
            'counts' => collect(TransitionRating::cases())->mapWithKeys(fn (TransitionRating $rating) => [
                $rating->value => count(array_filter($set->mixes, fn ($mix) => $mix->rating === $rating)),
            ])->all(),
            'songs' => $this->runningOrder($set, $copies),
        ]);
    }

    /**
     * @param  list<int|string>  $ids
     * @return array<int, CanonicalTrack> By ID
     */
    protected function songs(array $ids): array
    {
        $ids = array_values(array_unique(array_map(intval(...), $ids)));

        if ($ids === []) {
            throw new ToolRefused(__('mcp.build_setlist.no_songs'));
        }

        $songs = CanonicalTrack::query()->with('artist')->findMany($ids)->keyBy('id')->all();
        $missing = array_diff($ids, array_keys($songs));

        if ($missing !== []) {
            throw new ToolRefused(__('mcp.build_setlist.unknown_songs', ['ids' => implode(', ', $missing)]));
        }

        return $songs;
    }

    /**
     * Each artist's songs, most played first, taking turns so none is crowded out
     *
     * @param  list<string>  $artists
     * @return list<int>
     */
    protected function songsBy(array $artists): array
    {
        $ranked = [];

        foreach ($artists as $artist) {
            $ids = app(ArtistCredits::class)->songsBy($artist)->modelKeys();

            if ($ids === []) {
                throw new ToolRefused(__('mcp.build_setlist.unknown_artist', ['name' => $artist]));
            }

            foreach ($ids as $rank => $id) {
                $ranked[$rank][] = $id;
            }
        }

        ksort($ranked);

        return array_values(array_unique(array_merge(...$ranked)));
    }

    /**
     * The library track to use for each song, refusing any that isn't a copy of its song
     *
     * @param  list<array{song_id: int|string, library_track_id: int|string}>  $chosen
     * @return array<int, int> By song ID
     */
    protected function copies(array $chosen): array
    {
        $chosen = array_column($chosen, 'library_track_id', 'song_id');
        $valid = array_map(fn (LibraryTrack $track) => $track->id, app(SongCopies::class)->valid($chosen));
        $wrong = array_diff_key($chosen, $valid);

        if ($wrong !== []) {
            throw new ToolRefused(__('mcp.build_setlist.unknown_copies', ['ids' => implode(', ', array_keys($wrong))]));
        }

        return $valid;
    }

    /**
     * @param  array<int, int>  $copies  The library track chosen for a song, by song ID
     * @return list<array<string, mixed>>
     */
    protected function runningOrder(BuiltSet $set, array $copies): array
    {
        $startsAt = 0;
        $order = [];

        foreach ($set->songs as $index => $song) {
            $order[] = [
                'song_id' => $song->id,
                'library_track_id' => $copies[$song->id] ?? null,
                'title' => $song->title,
                'artist' => $song->artist?->name,
                'bpm' => $song->bpm === null ? null : (float) $song->bpm,
                'key' => $song->key?->value,
                'must_play' => $set->isMustPlay($song),
                'starts_at' => $this->clock($startsAt),
                'plays_for' => $this->clock($set->playTimes[$index]),
                // How the song before it mixes into it
                'mix_in' => $index === 0 ? null : $set->mixes[$index - 1]->toArray(),
            ];
            $startsAt += $set->playTimes[$index];
        }

        return $order;
    }

    /**
     * Seconds as e.g. 2:24 or 1:02:24
     */
    protected function clock(int $seconds): string
    {
        return $seconds >= 3600
            ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60)
            : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
