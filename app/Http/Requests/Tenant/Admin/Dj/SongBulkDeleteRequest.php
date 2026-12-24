<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Models\Dj\CanonicalTrack;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Songs selected on a page to delete, or to see what deleting them would do
 */
class SongBulkDeleteRequest extends FormRequest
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
        return [
            // The most a page shows
            'song_ids' => ['required', 'array', 'min:1', 'max:100'],
            'song_ids.*' => ['integer', 'distinct', Rule::exists(CanonicalTrack::class, 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'song_ids' => __('dj.songs.bulk.fields.songs'),
        ];
    }

    /**
     * @return Collection<int, CanonicalTrack>
     */
    public function songs(): Collection
    {
        return CanonicalTrack::query()->whereKey($this->validated('song_ids'))->orderBy('id')->get();
    }
}
