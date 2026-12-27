<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Data\Dj\SetBrief;
use App\Models\Dj\CanonicalTrack;
use App\Services\Dj\Mixing\NextSongs;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * A set being built song by song, to suggest the next song for. Nothing is saved.
 */
class SetlistNextSongRequest extends SetlistBuildRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // The set so far, in order. Checked in one go, as it's sent with every song added.
            'song_ids' => ['array', 'list', 'max:'.SetBrief::MAX_SONGS, Rule::exists(CanonicalTrack::class, 'id')],
            'song_ids.*' => ['integer', 'distinct'],
            // How many to suggest, and those already suggested, oldest first
            'suggestions' => ['required', 'integer', Rule::in(NextSongs::COUNTS)],
            'seen' => ['array', 'list', 'max:1000'],
            'seen.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'song_ids' => __('dj.setlists.songs'),
            'suggestions' => __('dj.setlists.builder.fields.suggestions'),
        ];
    }

    /**
     * @return list<int>
     */
    public function songIds(): array
    {
        return $this->ids('song_ids');
    }

    /**
     * @return list<int>
     */
    public function seenIds(): array
    {
        return $this->ids('seen');
    }
}
