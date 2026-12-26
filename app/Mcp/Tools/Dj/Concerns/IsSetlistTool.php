<?php

namespace App\Mcp\Tools\Dj\Concerns;

use App\Data\Dj\MixingRules;
use App\Enums\Api\ApiTokenAbility;
use App\Enums\Api\ContentScope;
use App\Enums\Dj\KeyRule;
use App\Enums\Dj\SetlistSongType;
use App\Enums\TenantModule;
use App\Http\Requests\Tenant\Admin\Dj\SetlistMixingRulesRequest;
use App\Http\Resources\Tenant\Admin\Dj\SetlistItemResource;
use App\Mcp\Support\AdminRequest;
use App\Mcp\Support\ToolRefused;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\JsonSchema\Types\ObjectType;

/**
 * The DJ setlist tools: their ability and module, the API they refresh, and how they find and
 * show setlists. A gig's requests list shares the model, but is the request queue's, so it's
 * never found here.
 */
trait IsSetlistTool
{
    public function ability(): ApiTokenAbility
    {
        return ApiTokenAbility::McpDjSetlists;
    }

    protected function module(): TenantModule
    {
        return TenantModule::Dj;
    }

    protected function contentScope(): ContentScope
    {
        return ContentScope::Dj;
    }

    protected function findSetlist(int $id): SongList
    {
        return $this->setlists()->find($id)
            ?? throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'setlist']));
    }

    protected function findItem(SongList $setlist, int $itemId): SongListItem
    {
        return $setlist->items()->find($itemId)
            ?? throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'song on this setlist']));
    }

    /**
     * The mixing rules a tool can be sent, all optional
     */
    protected function mixingRulesSchema(JsonSchema $schema): ObjectType
    {
        return $schema->object([
            'key_rule' => $schema->string()->enum(KeyRule::class)->description('off, harmonic (the same key, its Camelot neighbours, and its relative major or minor) or fuzzy (the same or a neighbouring Camelot number, whatever the letter)'),
            'key_required' => $schema->boolean()->description('Whether keys that don\'t match are a clash, rather than ok'),
            'key_shift' => $schema->integer()->min(0)->max(MixingRules::MAX_KEY_SHIFT)->description('How many semitones a song can be moved to match'),
            'max_bpm_change' => $schema->number()->min(0.5)->max(50)->description('The biggest BPM change between two songs, as a percentage'),
            'allow_half_time' => $schema->boolean()->description('Whether 70 BPM can go into 140, and back'),
            'play_percent' => $schema->integer()->min(10)->max(100)->description('How much of each song is played, as a percentage of its length'),
            'play_seconds' => $schema->integer()->min(15)->max(1200)->nullable()->description('The same play time for every song instead of a percentage, e.g. 60; null goes back to the percentage'),
        ]);
    }

    /**
     * The setlist's mixing rules with the given ones changed, checked as the admin checks them
     *
     * @param  array<string, mixed>  $changes
     */
    protected function mixingRulesFrom(array $changes, SongList $setlist, User $user): MixingRules
    {
        // Asking for a percentage means it instead of a set time
        if (isset($changes['play_percent'])) {
            $changes += ['play_seconds' => null];
        }

        return AdminRequest::validate(
            SetlistMixingRulesRequest::class, [...$setlist->mixingRules()->toArray(), ...$changes], $user, ['setlist' => $setlist],
        )->mixingRules();
    }

    /**
     * Setlists with their gig and how many songs of each type they have
     *
     * @return Builder<SongList>
     */
    protected function setlists(): Builder
    {
        return SongList::query()->setlists()->with('gig')->withCount(collect(SetlistSongType::cases())->mapWithKeys(fn (SetlistSongType $type) => [
            "items as {$type->value}_count" => fn (Builder $items) => $items->where('type', $type),
        ])->all());
    }

    /**
     * A setlist in a list. Expects it from setlists().
     *
     * @return array<string, mixed>
     */
    protected function setlistSummary(SongList $setlist): array
    {
        $gig = $setlist->gig;

        return [
            'id' => $setlist->id,
            'name' => $setlist->name,
            'description' => $setlist->description,
            'visibility' => $setlist->visibility->value,
            'gig' => $gig === null ? null : [
                'id' => $gig->id,
                'name' => $gig->name,
                'starts_at' => $gig->starts_at->toIso8601String(),
                'timezone' => $gig->timezone,
            ],
            'counts' => collect(SetlistSongType::cases())->mapWithKeys(fn (SetlistSongType $type) => [
                $type->value => (int) $setlist->getAttribute("{$type->value}_count"),
            ])->all(),
            'url' => route('admin.dj.setlists.show', $setlist),
        ];
    }

    /**
     * A setlist with its songs in order, as it is now
     *
     * @return array<string, mixed>
     */
    protected function setlistDetail(SongList $setlist): array
    {
        $setlist = $this->findSetlist($setlist->id);
        $items = $setlist->items()->with(['song.artist', 'song.libraryTracks.library', 'addedBy', 'guestPass'])->get();

        return [
            ...$this->setlistSummary($setlist),
            'mixing_rules' => $setlist->mixingRules()->toArray(),
            'songs' => $items->map(fn (SongListItem $item) => (new SetlistItemResource($item))->resolve())->values()->all(),
        ];
    }
}
