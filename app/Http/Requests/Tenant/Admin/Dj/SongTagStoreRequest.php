<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Enums\Dj\SongTagCategory;
use App\Http\Requests\Tenant\Admin\Dj\Concerns\ValidatesSongTagName;
use App\Models\Dj\SongTag;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adds a tag to the list songs can be tagged from
 */
class SongTagStoreRequest extends FormRequest
{
    use ValidatesSongTagName;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', SongTag::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'category' => ['required', Rule::enum(SongTagCategory::class)->only(SongTagCategory::editable())],
            'name' => ['bail', 'required', ...$this->songTagNameRules($this->enum('category', SongTagCategory::class))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'category' => __('dj.song_tags.fields.category'),
            'name' => __('dj.song_tags.fields.name'),
        ];
    }

    public function category(): SongTagCategory
    {
        return SongTagCategory::from($this->validated('category'));
    }
}
