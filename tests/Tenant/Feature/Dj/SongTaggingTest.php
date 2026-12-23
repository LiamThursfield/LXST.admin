<?php

use App\Enums\Dj\SongTagCategory;
use App\Enums\Dj\SongTagSource;
use App\Enums\TenantModule;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Dj\Matching\CanonicalAssigner;
use App\Services\Dj\Matching\CanonicalMerger;
use App\Services\Dj\Tags\SongTagger;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = $this->createUserWithPermissions([DjPermission::ViewLibrary, DjPermission::ManageLibrary]);
    $this->actingAs($this->user);
    $this->tagger = app(SongTagger::class);
});

/**
 * A tag from the starter list
 */
function starterTag(string $name, SongTagCategory $category = SongTagCategory::Genre): SongTag
{
    return SongTag::query()->where('category', $category)->where('name', $name)->sole();
}

function energy(int $level): SongTag
{
    return starterTag((string) $level, SongTagCategory::Energy);
}

/**
 * The song's tags as "name: source"
 *
 * @return list<string>
 */
function songTags(CanonicalTrack $song): array
{
    return app(SongTagger::class)->tagsFor($song->fresh())
        ->map(fn (SongTagAssignment $row) => "{$row->tag->name}: {$row->source->value}")
        ->all();
}

test('every site starts with tags in each category, with five energy levels', function () {
    $tags = SongTag::query()->ordered()->get()->groupBy(fn (SongTag $tag) => $tag->category->value);

    expect($tags->keys()->all())->toEqualCanonicalizing(array_column(SongTagCategory::cases(), 'value'))
        ->and($tags['energy']->pluck('position', 'name')->all())->toBe(['1' => 1, '2' => 2, '3' => 3, '4' => 4, '5' => 5]);

    // Later matching looks tags up by this key
    foreach (SongTag::all() as $tag) {
        expect($tag->match_key)->toBe(SongTag::keyFor($tag->name));
    }
});

test('names match ignoring case, punctuation, accents and spaces', function (string $name) {
    expect(SongTag::keyFor($name))->toBe('afrohouse');
})->with(['Afro House', 'Afrohouse', 'afro-house', ' ÁFRO  house!']);

test('a song page shows its tags by category, with where each came from', function () {
    $song = CanonicalTrack::factory()->create();
    $hidden = SongTag::factory()->hidden()->create();
    $this->tagger->add($song, starterTag('Pop'), SongTagSource::Rekordbox);
    $this->tagger->add($song, starterTag('House'), SongTagSource::Manual, $this->user);

    $this->get(route('admin.dj.songs.show', $song))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('tagCategories', count(SongTagCategory::cases()))
            ->where('tagCategories.0.value', 'genre')
            ->where('tagCategories.0.tags', [
                ['id' => starterTag('House')->id, 'name' => 'House', 'source' => 'manual', 'source_label' => 'By hand', 'needs_review' => false, 'playlists' => []],
                ['id' => starterTag('Pop')->id, 'name' => 'Pop', 'source' => 'rekordbox', 'source_label' => 'Rekordbox', 'needs_review' => false, 'playlists' => []],
            ])
            ->where('tagCategories.0.options', fn ($options) => $options->contains('name', 'Techno') && ! $options->contains('id', $hidden->id))
            ->where('tagCategories.4.value', 'general')
            ->where('tagCategories.4.is_single', false)
            ->where('tagCategories.5.is_single', true)
            ->has('tagCategories.5.options', 5)
        );
});

test('a song can be tagged by hand, and a tag added by hand taken off again', function () {
    $song = CanonicalTrack::factory()->create();

    foreach (['House', 'Pop'] as $name) {
        $this->from(route('admin.dj.songs.show', $song))
            ->post(route('admin.dj.songs.tags.store', $song), ['song_tag_id' => starterTag($name)->id])
            ->assertRedirect(route('admin.dj.songs.show', $song));
    }

    expect(songTags($song))->toBe(['House: manual', 'Pop: manual'])
        ->and($song->tagAssignments()->pluck('user_id')->unique()->all())->toBe([$this->user->id]);

    $this->delete(route('admin.dj.songs.tags.destroy', [$song, starterTag('House')]))->assertRedirect();

    // No other source has it, so there's nothing to keep off
    expect(songTags($song))->toBe(['Pop: manual'])
        ->and($song->tagAssignments()->count())->toBe(1);
});

test('only tags still offered can be added', function (Closure $tagId) {
    $song = CanonicalTrack::factory()->create();

    $this->post(route('admin.dj.songs.tags.store', $song), ['song_tag_id' => $tagId()])->assertSessionHasErrors('song_tag_id');

    expect($song->tagAssignments()->exists())->toBeFalse();
})->with([
    'none given' => [fn () => null],
    'unknown' => [fn () => 999_999],
    'hidden' => [fn () => SongTag::factory()->hidden()->create()->id],
]);

test('a tag taken off by hand stays off when its source adds it again, until added by hand', function (SongTagSource $source) {
    $song = CanonicalTrack::factory()->create();
    $house = starterTag('House');
    $this->tagger->add($song, $house, $source);

    $this->delete(route('admin.dj.songs.tags.destroy', [$song, $house]))->assertRedirect();
    // As an import does: it replaces its own rows
    $song->tagAssignments()->where('source', $source)->delete();
    $this->tagger->add($song, $house, $source);

    expect(songTags($song))->toBe([]);

    $this->tagger->add($song, $house, SongTagSource::Manual, $this->user);

    expect(songTags($song))->toBe(['House: manual']);
})->with([SongTagSource::Rekordbox, SongTagSource::Ai]);

test('a tag from several sources shows once, from the highest', function () {
    $song = CanonicalTrack::factory()->create();
    $house = starterTag('House');

    $this->tagger->add($song, $house, SongTagSource::Ai);
    $this->tagger->add($song, $house, SongTagSource::Rekordbox);
    expect(songTags($song))->toBe(['House: rekordbox']);

    $this->tagger->add($song, $house, SongTagSource::Manual);
    expect(songTags($song))->toBe(['House: manual']);
});

test('a song has one energy level, from the highest source', function () {
    $song = CanonicalTrack::factory()->create();

    $this->tagger->add($song, energy(2), SongTagSource::Ai);
    $this->tagger->add($song, energy(3), SongTagSource::Rekordbox);
    expect(songTags($song))->toBe(['3: rekordbox']);

    $this->tagger->add($song, energy(4), SongTagSource::Manual);
    $this->tagger->add($song, energy(5), SongTagSource::Manual);
    expect(songTags($song))->toBe(['5: manual'])
        ->and($song->tagAssignments()->where('source', SongTagSource::Manual)->count())->toBe(1);
});

test('clearing energy by hand does not bring up another source\'s level', function () {
    $song = CanonicalTrack::factory()->create();
    $this->tagger->add($song, energy(2), SongTagSource::Ai);
    $this->tagger->add($song, energy(3), SongTagSource::Rekordbox);
    $this->tagger->add($song, energy(5), SongTagSource::Manual);

    $this->delete(route('admin.dj.songs.tags.destroy', [$song, energy(5)]))->assertRedirect();

    expect(songTags($song))->toBe([]);
});

test('AI does not add to a category tagged by hand, but does to the others', function () {
    $song = CanonicalTrack::factory()->create();
    $this->tagger->add($song, starterTag('House'), SongTagSource::Manual);

    expect($this->tagger->add($song, starterTag('Pop'), SongTagSource::Ai))->toBeFalse()
        ->and($this->tagger->add($song, starterTag('Chill', SongTagCategory::Mood), SongTagSource::Ai))->toBeTrue()
        ->and(songTags($song))->toBe(['House: manual', 'Chill: ai']);
});

test('merging moves tags to the kept song, whose hand-made choices win', function () {
    [$target, $source] = CanonicalTrack::factory()->count(2)->create();
    $reviewedAt = now()->startOfSecond();

    // Taken off the kept song by hand, but added by hand to the other
    $this->tagger->add($target, starterTag('Pop'), SongTagSource::Rekordbox);
    $this->tagger->removeByHand($target, starterTag('Pop'));
    $this->tagger->add($source, starterTag('Pop'), SongTagSource::Manual);
    // Different energy levels by hand
    $this->tagger->add($target, energy(2), SongTagSource::Manual);
    $this->tagger->add($source, energy(5), SongTagSource::Manual);
    // Taken off the other song by hand, while the kept song has it from Rekordbox
    $this->tagger->add($target, starterTag('Dance'), SongTagSource::Rekordbox);
    $this->tagger->add($source, starterTag('Dance'), SongTagSource::Rekordbox);
    $this->tagger->removeByHand($source, starterTag('Dance'));
    // Only on the other song, or on both from AI and checked on one
    $this->tagger->add($source, starterTag('House'), SongTagSource::Rekordbox);
    $chill = starterTag('Chill', SongTagCategory::Mood);
    SongTagAssignment::factory()->fromAi()->create(['canonical_track_id' => $target->id, 'song_tag_id' => $chill->id]);
    SongTagAssignment::factory()->reviewed()->create(['canonical_track_id' => $source->id, 'song_tag_id' => $chill->id, 'reviewed_at' => $reviewedAt]);

    app(CanonicalMerger::class)->mergeTracks($target, $source);

    expect(songTags($target))->toBe(['House: rekordbox', 'Chill: ai', '2: manual'])
        ->and($target->tagAssignments()->where('source', SongTagSource::Ai)->sole()->reviewed_at?->equalTo($reviewedAt))->toBeTrue()
        ->and(SongTagAssignment::query()->where('canonical_track_id', '!=', $target->id)->exists())->toBeFalse();
});

test('a hand-made energy level on the merged song beats the kept song\'s from another source', function () {
    [$target, $source] = CanonicalTrack::factory()->count(2)->create();
    $this->tagger->add($target, energy(2), SongTagSource::Ai);
    $this->tagger->add($source, energy(4), SongTagSource::Manual);

    app(CanonicalMerger::class)->mergeTracks($target, $source);

    expect(songTags($target))->toBe(['4: manual']);
});

test('tags move with a song\'s last track when it is split off or reassigned', function (Closure $move) {
    $song = CanonicalTrack::factory()->create();
    $track = LibraryTrack::factory()->create(['canonical_track_id' => $song->id, 'genre' => 'Pop']);
    $this->tagger->add($song, starterTag('House'), SongTagSource::Manual);
    $this->tagger->add($song, starterTag('Pop'), SongTagSource::Rekordbox);

    $new = $move($track, new Collection([$track]));

    expect($song->fresh())->toBeNull()
        ->and($track->fresh()->canonical_track_id)->toBe($new->id)
        ->and(songTags($new))->toBe(['House: manual', 'Pop: rekordbox']);
})->with([
    'split' => [fn (LibraryTrack $track) => app(CanonicalMerger::class)->splitTrack($track)],
    'assigned to a new song' => [fn (LibraryTrack $track, Collection $tracks) => app(CanonicalAssigner::class)->assignTracksToNewSong($tracks, 'New')],
    'assigned to another song' => [fn (LibraryTrack $track, Collection $tracks) => app(CanonicalAssigner::class)->assignTracks($tracks, CanonicalTrack::factory()->create())],
]);

test('a song that keeps other tracks keeps its tags when one is split off', function () {
    $song = CanonicalTrack::factory()->create();
    [$track] = LibraryTrack::factory()->count(2)->create(['canonical_track_id' => $song->id]);
    $this->tagger->add($song, starterTag('House'), SongTagSource::Manual);

    $new = app(CanonicalMerger::class)->splitTrack($track);

    expect(songTags($song))->toBe(['House: manual'])
        ->and(songTags($new))->toBe([]);
});

test('clean-up keeps songs tagged by hand, but not for other sources\' tags', function () {
    $assignment = fn () => SongTagAssignment::factory()->for(CanonicalTrack::factory(), 'song');
    $byHand = $assignment()->create()->song;
    $others = [
        $assignment()->fromRekordbox()->create()->song,
        $assignment()->fromAi()->create()->song,
        $assignment()->reviewed()->create()->song,
        $assignment()->removed()->create()->song,
    ];

    $this->get(route('admin.dj.songs.index'))->assertInertia(fn (Assert $page) => $page->where('removableCount', 4));
    $this->post(route('admin.dj.songs.cleanup'))->assertRedirect();

    expect($byHand->fresh())->not->toBeNull()
        ->and(SongTagAssignment::query()->sole()->canonical_track_id)->toBe($byHand->id);

    foreach ($others as $song) {
        expect($song->fresh())->toBeNull();
    }
});

test('deleting a song on purpose deletes its tags, after saying how many were added by hand', function () {
    $song = CanonicalTrack::factory()->create();
    $this->tagger->add($song, starterTag('House'), SongTagSource::Manual);
    $this->tagger->add($song, starterTag('Pop'), SongTagSource::Rekordbox);

    $this->get(route('admin.dj.songs.show', $song))->assertInertia(fn (Assert $page) => $page->where('deleteCounts.tags', 1));
    $this->delete(route('admin.dj.songs.destroy', $song))->assertRedirect();

    expect(SongTagAssignment::query()->exists())->toBeFalse()
        ->and(starterTag('House')->exists)->toBeTrue();
});

test('users who can only view the library see tags but cannot change them', function () {
    $song = CanonicalTrack::factory()->create();
    $this->tagger->add($song, starterTag('House'), SongTagSource::Manual);
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));

    $this->get(route('admin.dj.songs.show', $song))->assertInertia(fn (Assert $page) => $page
        ->where('tagCategories.0.tags.0.name', 'House')
        ->where('tagCategories.0.options', []));
    $this->post(route('admin.dj.songs.tags.store', $song), ['song_tag_id' => starterTag('Pop')->id])->assertForbidden();
    $this->delete(route('admin.dj.songs.tags.destroy', [$song, starterTag('House')]))->assertForbidden();

    expect(songTags($song))->toBe(['House: manual']);
});

test('song tags are not found without the DJ module', function () {
    $song = CanonicalTrack::factory()->create();
    tenant()->update(['modules' => [TenantModule::Cms]]);

    $this->post(route('admin.dj.songs.tags.store', $song), ['song_tag_id' => starterTag('Pop')->id])->assertNotFound();
    $this->delete(route('admin.dj.songs.tags.destroy', [$song, starterTag('Pop')]))->assertNotFound();
});
