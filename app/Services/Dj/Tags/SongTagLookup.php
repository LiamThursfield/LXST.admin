<?php

namespace App\Services\Dj\Tags;

use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\SongTag;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds tags on the list by the names an AI assistant gives, ignoring case, punctuation and spaces,
 * and the closest ones to a name that isn't on it. Reads the list once, so use a new one per request.
 */
class SongTagLookup
{
    /** How alike names' keys must be to be suggested, out of 100 */
    protected const int ALIKE = 60;

    /** @var Collection<int, SongTag>|null */
    protected ?Collection $tags = null;

    /**
     * Every tag by category and position, hidden ones too
     *
     * @return Collection<int, SongTag>
     */
    public function all(): Collection
    {
        return $this->tags ??= SongTag::query()->ordered()->get();
    }

    /**
     * The categories a song is expected to have a tag in: all but the optional ones, and those the
     * DJ has hidden every tag of, as nothing could fill them
     *
     * @return list<SongTagCategory>
     */
    public function categoriesToTag(): array
    {
        return array_values(array_filter(
            SongTagCategory::cases(),
            fn (SongTagCategory $category) => ! $category->isOptional() && $this->offered($category)->isNotEmpty(),
        ));
    }

    /**
     * The tags still offered in a category
     *
     * @return Collection<int, SongTag>
     */
    public function offered(SongTagCategory $category): Collection
    {
        return $this->all()->where('category', $category)->where('is_hidden', false)->values();
    }

    public function find(SongTagCategory $category, string $name): ?SongTag
    {
        return $this->all()->where('category', $category)->firstWhere('match_key', SongTag::keyFor($name));
    }

    /**
     * Tags with the name in any category, apart from energy levels
     *
     * @return Collection<int, SongTag>
     */
    public function named(string $name): Collection
    {
        return $this->all()
            ->where('category', '!=', SongTagCategory::Energy)
            ->where('match_key', SongTag::keyFor($name))
            ->values();
    }

    /**
     * Up to three offered tags most like a name, closest first. The same name in another category
     * comes first, then alike names in the given category, or in all of them without one.
     *
     * @return list<array{category: string, name: string}>
     */
    public function closest(string $name, ?SongTagCategory $category = null): array
    {
        $key = SongTag::keyFor($name);

        $scores = $this->all()
            ->where('category', '!=', SongTagCategory::Energy)
            ->where('is_hidden', false)
            ->filter(fn (SongTag $tag) => $category === null || $tag->category === $category || $tag->match_key === $key)
            ->mapWithKeys(fn (SongTag $tag) => [$tag->id => $this->likeness($key, $tag->match_key)])
            ->filter(fn (float $score) => $score >= self::ALIKE)
            ->sortDesc()
            ->take(3);

        return array_values($scores->keys()
            ->map(fn (int $id) => $this->all()->sole('id', $id))
            ->map(fn (SongTag $tag) => ['category' => $tag->category->value, 'name' => $tag->name])
            ->all());
    }

    protected function likeness(string $first, string $second): float
    {
        similar_text($first, $second, $percent);

        return $percent;
    }
}
