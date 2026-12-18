<?php

namespace App\Mcp\Tools\Dj;

use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsMatchingTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\User;
use App\Services\Dj\Matching\MatchSuggestions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListMatchSuggestions extends McpTool
{
    use IsMatchingTool;

    protected string $name = 'list_match_suggestions';

    protected string $description = 'Pairs of songs (by the same artist) or artists whose names are very alike but weren\'t matched automatically, most alike first: typos, spellings and punctuation, but also different songs with similar titles. Check each pair with get_song or get_artist, then merge it (merge_songs, merge_artists) or dismiss it (dismiss_match).';

    public function schema(JsonSchema $schema): array
    {
        return [
            'record' => $schema->string()->enum(['song', 'artist'])->required(),
            'limit' => $schema->integer()->min(1)->max(100)->default(50),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', CanonicalTrack::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate([
            'record' => ['required', Rule::in(['song', 'artist'])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $suggestions = app(MatchSuggestions::class);
        $limit = (int) ($validated['limit'] ?? 50);

        if ($validated['record'] === 'artist') {
            $pairs = $suggestions->artists($limit)->map(fn (array $pair) => [
                'similarity' => $pair['similarity'],
                'first' => $this->artistSummary($pair['first']->loadCount('tracks')),
                'second' => $this->artistSummary($pair['second']->loadCount('tracks')),
            ]);
        } else {
            $pairs = $suggestions->tracks($limit)->map(fn (array $pair) => [
                'similarity' => $pair['similarity'],
                'first' => $this->songSummary($pair['first']),
                'second' => $this->songSummary($pair['second']),
            ]);
        }

        return $this->result([
            // Records imported before matching keys existed aren't compared until a re-match in the admin
            'needs_rematch' => CanonicalTrack::query()->whereNull('match_key')->exists() || CanonicalArtist::query()->whereNull('match_key')->exists(),
            'suggestions' => $pairs->values()->all(),
        ]);
    }
}
