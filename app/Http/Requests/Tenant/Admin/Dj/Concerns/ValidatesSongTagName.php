<?php

namespace App\Http\Requests\Tenant\Admin\Dj\Concerns;

use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\SongTag;
use Closure;
use Illuminate\Validation\Rule;

/**
 * A song tag's name, which no other tag in its category has, ignoring case, punctuation and spaces
 */
trait ValidatesSongTagName
{
    /**
     * @param  SongTag|null  $renaming  The tag being renamed, which can keep its own name
     * @return list<mixed>
     */
    protected function songTagNameRules(?SongTagCategory $category, ?SongTag $renaming = null): array
    {
        return [
            Rule::string()->max(60),
            function (string $attribute, mixed $value, Closure $fail) use ($category, $renaming): void {
                $key = SongTag::keyFor((string) $value);

                if ($key === '') {
                    $fail(__('dj.song_tags.errors.name_empty'));

                    return;
                }

                $taken = $category === null ? null : SongTag::query()
                    ->where('category', $category)
                    ->where('match_key', $key)
                    ->whereKeyNot($renaming?->id)
                    ->first();

                if ($taken !== null) {
                    $fail(__($taken->is_hidden ? 'dj.song_tags.errors.name_taken_hidden' : 'dj.song_tags.errors.name_taken', [
                        'name' => $taken->name,
                        'category' => $category->label(),
                    ]));
                }
            },
        ];
    }
}
