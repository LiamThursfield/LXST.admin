<?php

namespace App\Mcp\Tools\Dj;

use App\Enums\Dj\SongTagCategory;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsTaggingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\SongTag;
use App\Models\User;
use App\Services\Dj\Tags\SongTagLookup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListSongTags extends McpTool
{
    use IsTaggingTool;

    protected string $name = 'list_song_tags';

    protected string $description = 'The tags songs can have, by category. tag_songs only takes names from this list, so read it before tagging. The DJ changes the list in the admin.';

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', SongTag::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $lookup = new SongTagLookup;

        return $this->result([
            'categories' => array_map(fn (SongTagCategory $category) => [
                'category' => $category->value,
                'describes' => $this->describe($category),
                'tags' => $lookup->offered($category)->map(fn (SongTag $tag) => $category === SongTagCategory::Energy ? $tag->position : $tag->name)->all(),
            ], SongTagCategory::cases()),
        ]);
    }

    protected function describe(SongTagCategory $category): string
    {
        return match ($category) {
            SongTagCategory::Genre => 'What the song is. One or two usually fit.',
            SongTagCategory::Mood => 'How it feels.',
            SongTagCategory::Moment => 'When in a DJ set it works.',
            SongTagCategory::Setting => 'The kind of place or event it suits.',
            SongTagCategory::General => 'Anything else useful. Optional: a song without one isn\'t missing anything.',
            SongTagCategory::Energy => 'One level a song, for how hard it hits on a dance floor: 1 is background music, 3 keeps people dancing, 5 is the peak of the night.',
        };
    }
}
