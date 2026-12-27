<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * The song list's filters and order, with a name for the playlist
 */
class SongRekordboxRequest extends SongIndexRequest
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
            'name' => ['nullable', Rule::string()->max(255)],
        ];
    }

    public function playlistName(): string
    {
        return $this->string('name')->trim()->toString() ?: __('dj.songs.export.rekordbox.default_name');
    }
}
