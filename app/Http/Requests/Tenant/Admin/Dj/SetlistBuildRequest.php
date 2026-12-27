<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Data\Dj\MixingRules;
use App\Data\Dj\SetBrief;
use App\Data\Dj\SongPool;
use App\Enums\Dj\ReplyOrder;
use App\Enums\Dj\SetlistSongType;
use App\Enums\Dj\SongListKind;
use App\Enums\Dj\SongPreference;
use App\Enums\Dj\TagMatch;
use App\Http\Requests\Tenant\Admin\Dj\Concerns\ValidatesMixingRules;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\Dj\SongTag;
use App\Services\Dj\Mixing\SongPicker;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * What to build a set from: the songs to pick from, those that must be in it, how long it is and how
 * they should mix. Nothing is saved.
 */
class SetlistBuildRequest extends FormRequest
{
    use ValidatesMixingRules;

    protected ?SongList $setlist = null;

    /** @var list<int>|null */
    protected ?array $doNotPlays = null;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', SongList::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $songExists = Rule::exists(CanonicalTrack::class, 'id');

        return [
            // The setlist it's built from, if any
            'setlist_id' => ['nullable', 'integer', Rule::exists(SongList::class, 'id')->where('kind', SongListKind::Setlist)],
            'tags' => ['array', 'list', 'max:30'],
            'tags.*' => ['integer', Rule::exists(SongTag::class, 'id')],
            'tag_match' => ['required', Rule::enum(TagMatch::class)],
            'energy' => ['array', 'list'],
            'energy.*' => ['integer', 'between:1,5'],
            'bpm_min' => ['nullable', 'numeric', 'between:1,999'],
            'bpm_max' => ['nullable', 'numeric', 'between:1,999', Rule::when($this->filled('bpm_min'), 'gte:bpm_min')],
            'playlists' => ['array', 'list', 'max:20'],
            'playlists.*' => ['integer', Rule::exists(LibraryPlaylist::class, 'id')],
            'artists' => ['array', 'list', 'max:20'],
            'artists.*' => ['integer', Rule::exists(CanonicalArtist::class, 'id')],
            'exclude_gigs' => ['array', 'list', 'max:20'],
            'exclude_gigs.*' => ['integer', Rule::exists(Gig::class, 'id')],
            'preference' => ['required', Rule::enum(SongPreference::class)],
            'must_play' => ['array', 'list', 'max:'.SetBrief::MAX_SONGS],
            'must_play.*' => ['integer', $songExists],
            // Songs to hold on to from the last set built
            'keep' => ['array', 'list', 'max:'.SetBrief::MAX_SONGS],
            'keep.*' => ['integer', $songExists],
            // Copies already chosen, by song ID, to carry over to the next set built
            'copies' => ['array'],
            'copies.*' => ['integer'],
            'start_song_id' => ['nullable', 'integer', $songExists],
            'end_song_id' => ['nullable', 'integer', 'different:start_song_id', $songExists],
            'minutes' => ['nullable', 'required_without:song_count', 'prohibits:song_count', 'integer', 'between:'.SetBrief::MIN_MINUTES.','.SetBrief::MAX_MINUTES],
            'song_count' => ['nullable', 'integer', 'between:2,'.SetBrief::MAX_SONGS],
            'max_artist_run' => ['nullable', 'integer', 'between:1,'.SetBrief::MAX_SONGS],
            // An AI's reply to build from instead, and who orders its songs
            'reply' => ['nullable', 'string', 'max:50000'],
            'reply_order' => ['nullable', 'required_with:reply', Rule::enum(ReplyOrder::class)],
            'mixing_rules' => ['required', 'array'],
            ...$this->mixingRuleRules('mixing_rules.'),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $banned = array_intersect($this->wantedIds(), $this->doNotPlays());

            if ($banned !== []) {
                $validator->errors()->add($this->wantedField(), __('dj.setlists.builder.errors.do_not_play', [
                    'songs' => CanonicalTrack::query()->whereKey($banned)->orderBy('title')->pluck('title')->implode(', '),
                ]));
            }
        }];
    }

    /**
     * The field to say it on when a song wanted in the set is a do not play
     */
    protected function wantedField(): string
    {
        return 'must_play';
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $fields = ['tags', 'tag_match', 'energy', 'bpm_min', 'bpm_max', 'playlists', 'artists', 'exclude_gigs', 'preference', 'must_play', 'start_song_id', 'end_song_id', 'minutes', 'song_count', 'max_artist_run', 'reply'];

        return [
            ...array_combine($fields, array_map(fn (string $field) => __("dj.setlists.builder.fields.{$field}"), $fields)),
            ...$this->mixingRuleAttributes('mixing_rules.'),
        ];
    }

    public function mixingRules(): MixingRules
    {
        return $this->mixingRulesFrom($this->validated('mixing_rules'));
    }

    public function pool(SongPicker $picker): SongPool
    {
        return new SongPool(
            tagIds: $this->ids('tags'),
            tagMatch: TagMatch::from((string) $this->validated('tag_match')),
            energy: $this->ids('energy'),
            bpmMin: $this->validated('bpm_min') === null ? null : (float) $this->validated('bpm_min'),
            bpmMax: $this->validated('bpm_max') === null ? null : (float) $this->validated('bpm_max'),
            playlistIds: $this->ids('playlists'),
            artistIds: $this->ids('artists'),
            excludedIds: $this->excludedIds($picker),
            preference: SongPreference::from((string) $this->validated('preference')),
        );
    }

    /**
     * Songs that are never picked
     *
     * @return list<int>
     */
    protected function excludedIds(SongPicker $picker): array
    {
        return array_values(array_unique([...$this->doNotPlays(), ...$picker->playedAt($this->ids('exclude_gigs'))]));
    }

    /**
     * @param  list<int>  $candidateIds  Best first
     */
    public function brief(SongPicker $picker, array $candidateIds): SetBrief
    {
        $songId = fn (string $field): array => $this->validated($field) === null ? [] : [(int) $this->validated($field)];

        return new SetBrief(
            rules: $this->mixingRules(),
            mustPlay: $picker->songs(array_values(array_unique([...$this->ids('must_play'), ...$this->ids('keep')]))),
            candidates: $picker->songs(array_slice($candidateIds, 0, SongPicker::MAX_CANDIDATES)),
            start: $picker->songs($songId('start_song_id'))[0] ?? null,
            end: $picker->songs($songId('end_song_id'))[0] ?? null,
            minutes: $this->validated('minutes') === null ? null : (int) $this->validated('minutes'),
            songs: $this->validated('song_count') === null ? null : (int) $this->validated('song_count'),
            maxArtistRun: $this->validated('max_artist_run') === null ? null : (int) $this->validated('max_artist_run'),
            favourites: $picker->songs($this->maybes()),
        );
    }

    /**
     * The same, from only the songs an AI picked: the setlist's maybes are its to pick or leave
     *
     * @param  list<CanonicalTrack>  $picks
     */
    public function briefFromPicks(SongPicker $picker, array $picks): SetBrief
    {
        $brief = $this->brief($picker, []);

        return new SetBrief(
            rules: $brief->rules,
            mustPlay: $brief->mustPlay,
            start: $brief->start,
            end: $brief->end,
            minutes: $brief->minutes,
            songs: $brief->songs,
            maxArtistRun: $brief->maxArtistRun,
            favourites: $picks,
        );
    }

    public function reply(): string
    {
        return trim((string) $this->validated('reply'));
    }

    public function replyOrder(): ReplyOrder
    {
        return ReplyOrder::from((string) $this->validated('reply_order'));
    }

    /**
     * The songs that are always in the set because they were asked for, rather than kept from the last one
     *
     * @return list<int>
     */
    public function mustPlayIds(): array
    {
        return array_values(array_unique(array_filter([
            ...$this->ids('must_play'),
            (int) $this->input('start_song_id'),
            (int) $this->input('end_song_id'),
        ])));
    }

    /**
     * @return list<int>
     */
    protected function wantedIds(): array
    {
        return [...$this->mustPlayIds(), ...$this->ids('keep')];
    }

    /**
     * The setlist's maybes that can be played, as they're on it whatever the songs are narrowed down to
     *
     * @return list<int>
     */
    protected function maybes(): array
    {
        $ids = $this->setlist()?->items
            ->filter(fn (SongListItem $item) => $item->type === SetlistSongType::Maybe && $item->canonical_track_id !== null)
            ->pluck('canonical_track_id')
            ->diff($this->doNotPlays());

        if ($ids === null || $ids->isEmpty()) {
            return [];
        }

        return array_values(CanonicalTrack::query()
            ->whereKey($ids->all())
            ->whereHas('libraryTracks', fn ($tracks) => $tracks->present())
            ->orderBy('id')
            ->pluck('id')
            ->map(intval(...))
            ->all());
    }

    /**
     * @return list<int>
     */
    public function doNotPlays(): array
    {
        $setlist = $this->setlist();

        return $this->doNotPlays ??= $setlist === null ? [] : app(SongPicker::class)->doNotPlays($setlist);
    }

    protected function setlist(): ?SongList
    {
        $id = $this->integer('setlist_id');

        return $id === 0 ? null : $this->setlist ??= SongList::query()->setlists()->with('items')->find($id);
    }

    /**
     * @return list<int>
     */
    protected function ids(string $field): array
    {
        return array_values(array_map(intval(...), (array) $this->input($field, [])));
    }
}
