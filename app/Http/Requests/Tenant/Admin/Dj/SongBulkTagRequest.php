<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTag;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tags to add to, or take off, the songs selected on a page
 */
class SongBulkTagRequest extends FormRequest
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
        $adding = $this->routeIs('admin.dj.songs.bulk.tag');
        $tagExists = Rule::exists(SongTag::class, 'id');

        return [
            // The most a page shows
            'song_ids' => ['required', 'array', 'min:1', 'max:100'],
            'song_ids.*' => ['integer', 'distinct', Rule::exists(CanonicalTrack::class, 'id')],
            'song_tag_ids' => ['bail', 'required', 'array', 'min:1', 'max:20', ...($adding ? [$this->oneOfEachSingleCategory(...)] : [])],
            // Hidden tags can't be added, but can be taken off
            'song_tag_ids.*' => ['integer', 'distinct', $adding ? $tagExists->where('is_hidden', false) : $tagExists],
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
            'song_tag_ids.*' => __('dj.songs.tags.fields.tag'),
        ];
    }

    /**
     * @return Collection<int, CanonicalTrack>
     */
    public function songs(): Collection
    {
        return CanonicalTrack::query()->with('tagAssignments.tag')->whereKey($this->validated('song_ids'))->orderBy('id')->get();
    }

    /**
     * @return Collection<int, SongTag>
     */
    public function tags(): Collection
    {
        return SongTag::query()->whereKey($this->validated('song_tag_ids'))->ordered()->get();
    }

    /**
     * A song has only one energy level, so two can't be added at once
     */
    protected function oneOfEachSingleCategory(string $attribute, mixed $value, Closure $fail): void
    {
        $ids = array_filter((array) $value, is_numeric(...));

        foreach (SongTagCategory::cases() as $category) {
            if ($category->isSingle() && SongTag::query()->whereKey($ids)->where('category', $category)->count() > 1) {
                $fail(__('dj.songs.bulk.errors.one_energy'));
            }
        }
    }
}
