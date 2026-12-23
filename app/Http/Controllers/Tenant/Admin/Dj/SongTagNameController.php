<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Admin\Dj\SongTagNameRequest;
use App\Models\Dj\SongTag;
use App\Services\Dj\Tags\RekordboxNames;
use App\Services\Dj\Tags\RekordboxTagger;
use App\Services\Dj\Tags\SongTagList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * What the My Tag and genre names from Rekordbox mean. They're listed with the song tags (see
 * SongTagController). Names are sent rather than IDs, as most have nothing saved about them.
 */
class SongTagNameController extends Controller
{
    public function __construct(
        protected RekordboxNames $names,
        protected RekordboxTagger $tagger,
    ) {}

    public function update(SongTagNameRequest $request, SongTagList $list): RedirectResponse
    {
        $name = $request->string('name')->trim()->toString();

        $changed = DB::transaction(function () use ($request, $list, $name): int {
            if ($request->has('new_tag')) {
                $tag = $list->add($request->newTagCategory(), $request->string('new_tag.name')->trim()->toString());
                $this->names->point($name, [$tag->id]);
            } elseif ($request->boolean('is_ignored')) {
                $this->names->ignore($name);
            } else {
                $this->names->point($name, $request->tagIds());
            }

            return $this->tagger->syncNames([SongTag::keyFor($name)]);
        });

        return redirect()->back()->with('success', match (true) {
            $request->has('new_tag') => __('dj.song_tags.flash.added'),
            $request->boolean('is_ignored') => __('dj.song_tags.names.flash.ignored', ['name' => $name]),
            default => $this->savedMessage($changed),
        });
    }

    /**
     * Forgets what was chosen, so the name means the tags with the same name again, if there are any
     */
    public function destroy(Request $request): RedirectResponse
    {
        Gate::authorize('update', SongTag::class);

        $name = $request->validate(['name' => ['required', 'string', 'max:255']])['name'];

        $changed = DB::transaction(function () use ($name): int {
            $this->names->forget($name);

            return $this->tagger->syncNames([SongTag::keyFor($name)]);
        });

        return redirect()->back()->with('success', $this->savedMessage($changed));
    }

    protected function savedMessage(int $changed): string
    {
        return trans_choice('dj.song_tags.names.flash.saved', $changed, ['count' => $changed]);
    }
}
