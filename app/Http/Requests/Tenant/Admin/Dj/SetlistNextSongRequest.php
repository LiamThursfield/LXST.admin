<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Data\Dj\SetBrief;
use App\Enums\Dj\SetlistSongType;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongListItem;
use App\Services\Dj\Mixing\NextSongs;
use App\Services\Dj\Mixing\SongPicker;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * A set being built song by song, to suggest the next song for. With a setlist, it carries on from the
 * setlist's last song. Nothing is saved.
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
            // The songs picked so far, in order, leaving out those already on the setlist. Checked in one go, as it's sent with every song added.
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
     * The songs already on the setlist, in running order
     *
     * @return list<SongListItem>
     */
    public function setlistItems(): array
    {
        $items = $this->setlist()?->loadMissing('items.song.artist')->items
            ->reject(fn (SongListItem $item) => $item->type === SetlistSongType::DoNotPlay);

        return $items === null ? [] : array_values($items->all());
    }

    /**
     * @return list<int>
     */
    protected function excludedIds(SongPicker $picker): array
    {
        $setlist = $this->setlist();

        return array_values(array_unique([
            ...parent::excludedIds($picker),
            ...($setlist === null ? [] : $picker->planned($setlist)),
        ]));
    }

    /**
     * @return list<int>
     */
    protected function wantedIds(): array
    {
        return $this->songIds();
    }

    protected function wantedField(): string
    {
        return 'song_ids';
    }

    /**
     * @return list<int>
     */
    public function seenIds(): array
    {
        return $this->ids('seen');
    }
}
