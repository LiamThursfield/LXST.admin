<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Data\Dj\MixingRules;
use App\Data\Dj\SetBrief;
use App\Data\Dj\SongPool;
use App\Http\Requests\Tenant\Admin\Dj\Concerns\ValidatesMixingRules;
use App\Http\Requests\Tenant\Admin\Dj\Concerns\ValidatesSongPool;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongListItem;
use App\Services\Dj\Mixing\NextSongs;
use App\Services\Dj\Mixing\SongPicker;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What to suggest from during a gig, and how it should mix. Nothing is saved.
 */
class LiveSuggestionRequest extends FormRequest
{
    use ValidatesMixingRules;
    use ValidatesSongPool;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->can('viewRequests', SongListItem::class) && $user->can('viewAny', CanonicalTrack::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->songPoolRules(),
            // The song to mix out of, instead of the one playing
            'after_song_id' => ['nullable', 'integer', Rule::exists(CanonicalTrack::class, 'id')],
            'max_artist_run' => ['nullable', 'integer', 'between:1,'.SetBrief::MAX_SONGS],
            'suggestions' => ['required', 'integer', Rule::in(NextSongs::COUNTS)],
            // Those already suggested, oldest first
            'seen' => ['array', 'list', 'max:1000'],
            'seen.*' => ['integer'],
            'mixing_rules' => ['required', 'array'],
            ...$this->mixingRuleRules('mixing_rules.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...$this->songPoolAttributes(),
            'max_artist_run' => __('dj.setlists.builder.fields.max_artist_run'),
            'suggestions' => __('dj.setlists.builder.fields.suggestions'),
            ...$this->mixingRuleAttributes('mixing_rules.'),
        ];
    }

    public function mixingRules(): MixingRules
    {
        return $this->mixingRulesFrom($this->validated('mixing_rules'));
    }

    /**
     * @param  list<int>  $excludedIds  Songs that are never suggested, on top of those played at the gigs to leave out
     */
    public function pool(SongPicker $picker, array $excludedIds): SongPool
    {
        return $this->songPool(array_values(array_unique([...$excludedIds, ...$picker->playedAt($this->ids('exclude_gigs'))])));
    }

    public function maxArtistRun(): ?int
    {
        return $this->validated('max_artist_run') === null ? null : (int) $this->validated('max_artist_run');
    }

    public function afterSongId(): ?int
    {
        return $this->validated('after_song_id') === null ? null : (int) $this->validated('after_song_id');
    }

    /**
     * @return list<int>
     */
    public function seenIds(): array
    {
        return $this->ids('seen');
    }
}
