<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Models\Dj\CanonicalArtist;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Artists selected on a page to delete, or to see what deleting them would do
 */
class CanonicalArtistBulkDeleteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', CanonicalArtist::class) ?? false;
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
            'artist_ids' => ['required', 'array', 'min:1', 'max:100'],
            'artist_ids.*' => ['integer', 'distinct', Rule::exists(CanonicalArtist::class, 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'artist_ids' => __('dj.canonical_artists.title'),
        ];
    }

    /**
     * @return Collection<int, CanonicalArtist>
     */
    public function artists(): Collection
    {
        return CanonicalArtist::query()->whereKey($this->validated('artist_ids'))->orderBy('id')->get();
    }
}
