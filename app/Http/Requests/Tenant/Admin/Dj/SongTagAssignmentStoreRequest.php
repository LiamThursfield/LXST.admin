<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTag;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tags a song by hand
 */
class SongTagAssignmentStoreRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $song = $this->route('song');

        return $song instanceof CanonicalTrack && ($this->user()?->can('update', $song) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'song_tag_id' => ['required', 'integer', Rule::exists(SongTag::class, 'id')->where('is_hidden', false)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'song_tag_id' => __('dj.songs.tags.fields.tag'),
        ];
    }

    public function tag(): SongTag
    {
        return SongTag::query()->whereKey($this->integer('song_tag_id'))->firstOrFail();
    }
}
