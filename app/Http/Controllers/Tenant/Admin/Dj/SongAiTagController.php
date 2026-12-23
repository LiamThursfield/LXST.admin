<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Admin\Dj\SongAiTagRequest;
use App\Services\Dj\Tags\AiTagReview;
use Illuminate\Http\RedirectResponse;

/**
 * Checking the tags AI has added to songs, from the song list or a song's page (see AiTagReview)
 */
class SongAiTagController extends Controller
{
    public function __construct(protected AiTagReview $review) {}

    public function accept(SongAiTagRequest $request): RedirectResponse
    {
        return $this->done('accepted', $this->review->accept($request->songIds() ?? [], $request->tagIds()));
    }

    public function reject(SongAiTagRequest $request): RedirectResponse
    {
        return $this->done('rejected', $this->review->reject($request->songIds() ?? [], $request->user()));
    }

    public function undo(SongAiTagRequest $request): RedirectResponse
    {
        return $this->done('undone', $this->review->undo($request->songIds(), $request->validated('since')));
    }

    protected function done(string $message, int $count): RedirectResponse
    {
        return redirect()->back()->with('success', trans_choice("dj.songs.ai.flash.{$message}", $count, ['count' => $count]));
    }
}
