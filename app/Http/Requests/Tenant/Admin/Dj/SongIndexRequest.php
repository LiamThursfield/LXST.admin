<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Enums\Dj\MusicalKey;
use App\Enums\Dj\SongTagSource;
use App\Http\Requests\Tenant\Admin\Dj\Concerns\ValidatesLengthRange;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\SongTag;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SongIndexRequest extends FormRequest
{
    use ValidatesLengthRange;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', CanonicalTrack::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'filter' => ['nullable', 'array'],
            // Matches the title or the artist's name
            'filter.search' => ['nullable', Rule::string()->max(255)],
            // Not checked to exist: deleting an artist's last song deletes them too, then returns to this list
            'filter.artist_id' => ['nullable', 'integer'],
            'filter.verified' => ['nullable', Rule::in(['yes', 'no'])],
            // In more than one library, e.g. a master.db and an XML library
            'filter.shared' => ['nullable', 'boolean'],
            // In no library's latest import
            'filter.orphaned' => ['nullable', 'boolean'],
            // Hidden from song requests
            'filter.hidden' => ['nullable', 'boolean'],
            'filter.key' => ['nullable', Rule::enum(MusicalKey::class)],
            // Songs with all of the tags
            'filter.tags' => ['nullable', 'array', 'max:20'],
            'filter.tags.*' => ['integer', Rule::exists(SongTag::class, 'id')],
            // Songs at any of the levels
            'filter.energy' => ['nullable', 'array'],
            'filter.energy.*' => ['integer', 'between:1,5'],
            // With a tag from the source
            'filter.tag_source' => ['nullable', Rule::enum(SongTagSource::class)],
            // Showing AI tags nobody has checked
            'filter.ai_unchecked' => ['nullable', 'boolean'],
            // In a library's playlist
            'filter.playlist' => ['nullable', 'integer', Rule::exists(LibraryPlaylist::class, 'id')],
            'filter.untagged' => ['nullable', 'boolean'],
            'filter.bpm_min' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'filter.bpm_max' => ['nullable', 'numeric', 'min:0', 'max:999', Rule::when($this->filled('filter.bpm_min'), 'gte:filter.bpm_min')],
            ...$this->lengthRangeRules('filter.'),
            'sort' => ['nullable', Rule::in(['title', '-title', 'artist', '-artist', 'bpm', '-bpm', 'library_tracks_count', '-library_tracks_count'])],
            'per_page' => ['nullable', 'integer', Rule::in([25, 50, 100])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'filter.bpm_min' => __('dj.songs.filters.bpm_min'),
            'filter.bpm_max' => __('dj.songs.filters.bpm_max'),
            ...$this->lengthRangeAttributes('filter.'),
        ];
    }
}
