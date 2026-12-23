<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTag;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Songs whose AI tags to accept, reject or undo. Undoing can instead be for every song, since a day
 * or since the start.
 */
class SongAiTagRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', CanonicalTrack::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isUndoing = $this->routeIs('admin.dj.songs.ai-tags.undo');

        return [
            // The most a page shows
            'song_ids' => [$isUndoing ? 'required_without_all:since,all' : 'required', 'array', 'min:1', 'max:100'],
            'song_ids.*' => ['integer', 'distinct', Rule::exists(CanonicalTrack::class, 'id')],
            ...($isUndoing ? [
                'since' => ['date_format:Y-m-d', 'prohibits:song_ids,all'],
                // Said outright, so leaving everything out can't undo everything
                'all' => ['sometimes', 'accepted', 'prohibits:song_ids'],
            ] : [
                'song_tag_ids' => ['sometimes', 'array', 'min:1', 'max:100'],
                'song_tag_ids.*' => ['integer', 'distinct', Rule::exists(SongTag::class, 'id')],
            ]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'song_ids' => __('dj.songs.bulk.fields.songs'),
            'song_tag_ids' => __('dj.songs.bulk.fields.tags'),
            'since' => __('dj.songs.ai.fields.since'),
        ];
    }

    /**
     * @return list<int>|null
     */
    public function songIds(): ?array
    {
        return $this->ids('song_ids');
    }

    /**
     * @return list<int>|null
     */
    public function tagIds(): ?array
    {
        return $this->ids('song_tag_ids');
    }

    /**
     * @return list<int>|null
     */
    protected function ids(string $key): ?array
    {
        $ids = $this->validated($key);

        return is_array($ids) ? array_values(array_map(intval(...), $ids)) : null;
    }
}
