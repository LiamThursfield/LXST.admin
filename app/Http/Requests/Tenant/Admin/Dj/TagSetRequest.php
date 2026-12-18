<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Http\Requests\Tenant\Admin\Dj\Concerns\ValidatesTags;
use App\Models\Dj\TagSet;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creating or changing a named set of gig tags
 */
class TagSetRequest extends FormRequest
{
    use ValidatesTags;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $tagSet = $this->route('tagSet');

        return $tagSet instanceof TagSet
            ? $this->user()?->can('update', $tagSet) ?? false
            : $this->user()?->can('create', TagSet::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tagSet = $this->route('tagSet');

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique(TagSet::class, 'name')->ignore($tagSet instanceof TagSet ? $tagSet->id : null)],
            ...$this->tagRules('tags'),
            'tags' => ['required', 'array', 'min:1', 'max:'.self::MAX_TAGS],
            'is_default' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('dj.tag_sets.fields.name'),
            'tags' => __('dj.tag_sets.fields.tags'),
            'tags.*' => __('dj.tag_sets.fields.tag'),
        ];
    }

    /**
     * @return array{name: string, tags: list<string>, is_default: bool}
     */
    public function tagSetAttributes(): array
    {
        return [
            'name' => $this->string('name')->trim()->toString(),
            'tags' => $this->cleanTags('tags'),
            'is_default' => $this->boolean('is_default'),
        ];
    }
}
