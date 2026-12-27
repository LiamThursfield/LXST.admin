<?php

namespace App\Http\Requests\Tenant\Admin\Dj\Concerns;

use App\Data\Dj\SongPool;
use App\Enums\Dj\SongPreference;
use App\Enums\Dj\TagMatch;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\Gig;
use App\Models\Dj\LibraryPlaylist;
use App\Models\Dj\SongTag;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * For requests that say which songs to pick from
 */
trait ValidatesSongPool
{
    use ValidatesLengthRange;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function songPoolRules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'tags' => ['array', 'list', 'max:30'],
            'tags.*' => ['integer', Rule::exists(SongTag::class, 'id')],
            'tag_match' => ['required', Rule::enum(TagMatch::class)],
            'energy' => ['array', 'list'],
            'energy.*' => ['integer', 'between:1,5'],
            'bpm_min' => ['nullable', 'numeric', 'between:1,999'],
            'bpm_max' => ['nullable', 'numeric', 'between:1,999', Rule::when($this->filled('bpm_min'), 'gte:bpm_min')],
            ...$this->lengthRangeRules(),
            'playlists' => ['array', 'list', 'max:20'],
            'playlists.*' => ['integer', Rule::exists(LibraryPlaylist::class, 'id')],
            'artists' => ['array', 'list', 'max:20'],
            'artists.*' => ['integer', Rule::exists(CanonicalArtist::class, 'id')],
            'exclude_gigs' => ['array', 'list', 'max:20'],
            'exclude_gigs.*' => ['integer', Rule::exists(Gig::class, 'id')],
            'preference' => ['required', Rule::enum(SongPreference::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function songPoolAttributes(): array
    {
        $fields = ['search', 'tags', 'tag_match', 'energy', 'bpm_min', 'bpm_max', 'duration_min', 'duration_max', 'playlists', 'artists', 'exclude_gigs', 'preference'];

        return array_combine($fields, array_map(fn (string $field) => __("dj.setlists.builder.fields.{$field}"), $fields));
    }

    /**
     * @param  list<int>  $excludedIds  Songs that are never picked
     */
    protected function songPool(array $excludedIds): SongPool
    {
        return new SongPool(
            tagIds: $this->ids('tags'),
            tagMatch: TagMatch::from((string) $this->validated('tag_match')),
            energy: $this->ids('energy'),
            bpmMin: $this->validated('bpm_min') === null ? null : (float) $this->validated('bpm_min'),
            bpmMax: $this->validated('bpm_max') === null ? null : (float) $this->validated('bpm_max'),
            minMinutes: $this->validated('duration_min') === null ? null : (float) $this->validated('duration_min'),
            maxMinutes: $this->validated('duration_max') === null ? null : (float) $this->validated('duration_max'),
            playlistIds: $this->ids('playlists'),
            artistIds: $this->ids('artists'),
            excludedIds: $excludedIds,
            preference: SongPreference::from((string) $this->validated('preference')),
            search: trim((string) $this->validated('search')),
        );
    }

    /**
     * @return list<int>
     */
    protected function ids(string $field): array
    {
        return array_values(array_map(intval(...), (array) $this->input($field, [])));
    }
}
