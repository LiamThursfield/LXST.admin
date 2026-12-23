<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Enums\Dj\SongTagCategory;
use App\Http\Requests\Tenant\Admin\Dj\Concerns\ValidatesSongTagName;
use App\Models\Dj\SongTag;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Says what a My Tag or genre name from Rekordbox means: tags on the list, a new one, or nothing
 */
class SongTagNameRequest extends FormRequest
{
    use ValidatesSongTagName;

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
            'name' => ['bail', 'required', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                if (SongTag::keyFor((string) $value) === '') {
                    $fail(__('dj.song_tags.errors.name_empty'));
                }
            }],
            // One of these three
            'song_tag_ids' => ['required_without_all:new_tag,is_ignored', 'array', 'min:1', 'max:20', 'prohibits:new_tag,is_ignored'],
            'song_tag_ids.*' => ['integer', 'distinct', Rule::exists(SongTag::class, 'id')],
            'is_ignored' => ['sometimes', 'accepted', 'prohibits:new_tag'],
            'new_tag' => ['sometimes', 'array:category,name'],
            'new_tag.category' => ['required_with:new_tag', Rule::enum(SongTagCategory::class)->only(SongTagCategory::editable())],
            'new_tag.name' => ['bail', 'required_with:new_tag', ...$this->songTagNameRules($this->enum('new_tag.category', SongTagCategory::class))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'song_tag_ids.required_without_all' => __('dj.song_tags.errors.one_meaning'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('dj.song_tags.fields.name'),
            'song_tag_ids' => __('dj.song_tags.names.fields.tags'),
            'new_tag.category' => __('dj.song_tags.fields.category'),
            'new_tag.name' => __('dj.song_tags.fields.name'),
        ];
    }

    /**
     * @return list<int>
     */
    public function tagIds(): array
    {
        return array_values(array_map(intval(...), $this->validated('song_tag_ids')));
    }

    public function newTagCategory(): SongTagCategory
    {
        return SongTagCategory::from($this->validated('new_tag.category'));
    }
}
