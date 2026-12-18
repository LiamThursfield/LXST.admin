<?php

namespace App\Http\Requests\Tenant\Admin\Dj\Concerns;

/**
 * A list of tags, e.g. genres, on a gig or a tag set
 */
trait ValidatesTags
{
    /** The most tags a gig or set can have */
    public const int MAX_TAGS = 20;

    /**
     * @return array<string, array<mixed>>
     */
    protected function tagRules(string $field): array
    {
        return [
            $field => ['nullable', 'array', 'max:'.self::MAX_TAGS],
            "{$field}.*" => ['required', 'string', 'max:40'],
        ];
    }

    /**
     * The tags, trimmed, with blanks and repeats (in any case) left out, in the order given
     *
     * @return list<string>
     */
    protected function cleanTags(string $field): array
    {
        /** @var array<int, string> $tags */
        $tags = (array) ($this->validated($field) ?? []);

        return array_values(collect($tags)
            ->map(fn (string $tag) => trim($tag))
            ->filter(fn (string $tag) => $tag !== '')
            ->unique(fn (string $tag) => mb_strtolower($tag))
            ->all());
    }
}
