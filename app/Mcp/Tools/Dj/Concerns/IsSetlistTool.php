<?php

namespace App\Mcp\Tools\Dj\Concerns;

use App\Enums\Api\ApiTokenAbility;
use App\Enums\Api\ContentScope;
use App\Enums\Dj\SetlistSongType;
use App\Enums\TenantModule;
use App\Http\Resources\Tenant\Admin\Dj\SetlistItemResource;
use App\Mcp\Support\ToolRefused;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use Illuminate\Database\Eloquent\Builder;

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
        $items = $setlist->items()->with(['song.artist', 'addedBy', 'guestPass'])->get();

        return [
            ...$this->setlistSummary($setlist),
            'mixing_rules' => $setlist->mixingRules()->toArray(),
            'songs' => $items->map(fn (SongListItem $item) => (new SetlistItemResource($item))->resolve())->values()->all(),
        ];
    }
}
