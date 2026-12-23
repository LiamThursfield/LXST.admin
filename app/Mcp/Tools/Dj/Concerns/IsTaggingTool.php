<?php

namespace App\Mcp\Tools\Dj\Concerns;

use App\Enums\Api\ApiTokenAbility;
use App\Enums\Api\ContentScope;
use App\Enums\Dj\SongTagCategory;
use App\Enums\TenantModule;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Services\Dj\Tags\SongTagger;
use App\Services\Dj\Tags\SongTagLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\JsonSchema\Types\Type;

/**
 * The DJ song tagging tools: their ability and module, and how they read tags sent by name
 */
trait IsTaggingTool
{
    use ShowsSongTags;

    public function ability(): ApiTokenAbility
    {
        return ApiTokenAbility::McpDjTags;
    }

    protected function module(): TenantModule
    {
        return TenantModule::Dj;
    }

    protected function contentScope(): ContentScope
    {
        return ContentScope::Dj;
    }

    /**
     * A song with tag names by category, as tag_songs and remove_song_tags take them
     *
     * @return array<string, Type>
     */
    protected function songTagsSchema(JsonSchema $schema): array
    {
        $fields = ['id' => $schema->integer()->required()->description('The song\'s id')];

        foreach (SongTagCategory::editable() as $category) {
            $fields[$category->value] = $schema->array()->items($schema->string())->max(10)->description('Tag names from list_song_tags');
        }

        return [...$fields, 'energy' => $schema->integer()->min(1)->max(5)];
    }

    /**
     * @return array<string, mixed>
     */
    protected function songTagsRules(): array
    {
        $keys = array_map(fn (SongTagCategory $category) => $category->value, SongTagCategory::cases());
        $rules = [
            'songs' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'songs.*' => ['required', 'array:id,'.implode(',', $keys)],
            'songs.*.id' => ['required', 'integer', 'distinct'],
            'songs.*.energy' => ['nullable', 'integer', 'between:1,5'],
        ];

        foreach (SongTagCategory::editable() as $category) {
            $rules["songs.*.{$category->value}"] = ['nullable', 'array', 'list', 'max:10'];
            $rules["songs.*.{$category->value}.*"] = ['required', 'string', 'max:60'];
        }

        return $rules;
    }

    /**
     * The tags sent for a song. Names that aren't on the list are added to the unknown ones, with the
     * closest that are.
     *
     * @param  array<string, mixed>  $sent
     * @param  array<string, array{category: string, name: string, closest: list<array{category: string, name: string}>, song_ids: list<int>}>  $unknown
     * @return list<SongTag>
     */
    protected function tagsSent(array $sent, SongTagLookup $lookup, array &$unknown, bool $allowHidden = false): array
    {
        $tags = [];

        foreach (SongTagCategory::cases() as $category) {
            foreach (array_filter((array) ($sent[$category->value] ?? []), fn (mixed $name) => $name !== null) as $name) {
                $name = (string) $name;
                $tag = $lookup->find($category, $name);

                if ($tag !== null && ($allowHidden || ! $tag->is_hidden)) {
                    $tags[$tag->id] = $tag;

                    continue;
                }

                $key = "{$category->value}|{$name}";
                $unknown[$key] ??= ['category' => $category->value, 'name' => $name, 'closest' => $lookup->closest($name, $category), 'song_ids' => []];
                $unknown[$key]['song_ids'][] = (int) $sent['id'];
            }
        }

        return array_values($tags);
    }

    /**
     * Each song's tag names, for the audit log
     *
     * @param  Collection<int, CanonicalTrack>  $songs
     * @return array{songs: array<int, list<string>>}
     */
    protected function tagNames(Collection $songs): array
    {
        $songs->load('tagAssignments.tag');
        $names = [];

        foreach ($songs as $song) {
            $names[$song->id] = array_values(app(SongTagger::class)->tagsFor($song)
                ->map(fn (SongTagAssignment $row) => $row->tag->category === SongTagCategory::Energy ? "Energy {$row->tag->name}" : $row->tag->name)
                ->all());
        }

        return ['songs' => $names];
    }
}
