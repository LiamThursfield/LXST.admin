<?php

namespace App\Mcp\Tools\Dj;

use App\Data\Dj\Transition;
use App\Enums\Dj\TransitionRating;
use App\Mcp\Support\ToolCall;
use App\Mcp\Tools\Dj\Concerns\IsSetlistTool;
use App\Mcp\Tools\McpTool;
use App\Models\Dj\SongList;
use App\Models\Dj\SongListItem;
use App\Models\User;
use App\Services\Dj\Mixing\TransitionRater;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class CheckSetlist extends McpTool
{
    use IsSetlistTool;

    protected string $name = 'check_setlist';

    protected string $description = 'Rates how well each song on a setlist mixes into the next in its running order, by BPM and key, under the setlist\'s mixing rules (update_setlist changes them): good, ok (works, with a key shift, half or double time, or keys that clash when matching is only preferred), clash (breaks a rule) or unknown (a BPM or key isn\'t known, e.g. a custom song). Songs marked do_not_play are left out. Also gives about how long the set is, by the rules\' play time. Fix clashes with reorder_setlist, or a song in between.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function userCan(User $user): bool
    {
        return $user->can('viewAny', SongList::class);
    }

    protected function run(Request $request, User $user, ToolCall $call): Response|ResponseFactory
    {
        $validated = $request->validate(['id' => ['required', 'integer']]);
        $setlist = $this->findSetlist((int) $validated['id'])->load('items.song.artist');
        $call->target('setlist', $setlist);

        $transitions = collect(app(TransitionRater::class)->forSetlist($setlist));
        $items = $setlist->items->keyBy('id');
        $song = function (int $itemId) use ($items): array {
            /** @var SongListItem $item */
            $item = $items->get($itemId);

            return [
                'item_id' => $item->id,
                'title' => $item->title(),
                'artist' => $item->artist(),
                'bpm' => $item->song?->bpm === null ? null : (float) $item->song->bpm,
                'key' => $item->song?->key?->value,
            ];
        };

        return $this->result([
            'setlist' => ['id' => $setlist->id, 'name' => $setlist->name, 'mixing_rules' => $setlist->mixingRules()->toArray()],
            'length_minutes' => round($setlist->playingTime() / 60, 1),
            'counts' => collect(TransitionRating::cases())->mapWithKeys(fn (TransitionRating $rating) => [
                $rating->value => $transitions->where('rating', $rating)->count(),
            ])->all(),
            'transitions' => $transitions->map(fn (Transition $transition) => [
                'from' => $song($transition->from_item_id),
                'to' => $song($transition->to_item_id),
                ...collect($transition->toArray())->except(['from_item_id', 'to_item_id'])->all(),
            ])->all(),
        ]);
    }
}
