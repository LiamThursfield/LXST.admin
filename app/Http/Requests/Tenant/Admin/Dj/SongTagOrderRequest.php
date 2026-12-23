<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\SongTag;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The order of a category's song tags, e.g. after dragging
 */
class SongTagOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', SongTag::class) ?? false;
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
            'song_tag_ids' => ['required', 'array', 'max:1000'],
            'song_tag_ids.*' => ['integer'],
        ];
    }

    public function category(): SongTagCategory
    {
        return SongTagCategory::from($this->validated('category'));
    }

    /**
     * @return list<int>
     */
    public function tagIds(): array
    {
        return array_values(array_map(intval(...), $this->validated('song_tag_ids')));
    }
}
