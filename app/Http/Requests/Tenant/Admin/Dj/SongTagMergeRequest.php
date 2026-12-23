<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Models\Dj\SongTag;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Merges a song tag into another one of its category
 */
class SongTagMergeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('songTag')) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var SongTag $tag */
        $tag = $this->route('songTag');

        return [
            'into_id' => [
                'required',
                'integer',
                Rule::notIn([$tag->id]),
                Rule::exists(SongTag::class, 'id')->where('category', $tag->category->value)->where('is_hidden', false),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'into_id' => __('dj.song_tags.fields.into'),
        ];
    }

    public function into(): SongTag
    {
        return SongTag::query()->whereKey($this->integer('into_id'))->firstOrFail();
    }
}
