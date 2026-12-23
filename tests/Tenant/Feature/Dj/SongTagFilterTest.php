<?php

use App\Enums\Dj\SongTagCategory;
use App\Enums\Dj\SongTagSource;
use App\Enums\TenantModule;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Dj\Tags\SongTagger;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = $this->createUserWithPermissions([DjPermission::ViewLibrary, DjPermission::ManageLibrary]);
    $this->actingAs($this->user);
    $this->tagger = app(SongTagger::class);
    $this->tag = fn (string $name, SongTagCategory $category = SongTagCategory::Genre): SongTag => SongTag::query()->where('category', $category)->where('name', $name)->sole();
    $this->level = fn (int $level): SongTag => ($this->tag)((string) $level, SongTagCategory::Energy);
    $this->song = fn (string $title): CanonicalTrack => CanonicalTrack::factory()->create(['title' => $title]);
    $this->tagsOf = fn (CanonicalTrack $song): array => $this->tagger->tagsFor($song->fresh())
        ->map(fn (SongTagAssignment $row) => "{$row->tag->name}: {$row->source->value}")
        ->all();
    $this->titles = function (array $filter): array {
        $titles = [];
        $this->get(route('admin.dj.songs.index', ['filter' => $filter]))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$titles) {
                $titles = array_column($page->toArray()['props']['songs']['data'], 'title');
            });

        return $titles;
    };
});

test('the song list shows each song\'s tags, and every tag to filter by', function () {
    $song = ($this->song)('Water');
    $this->tagger->add($song, ($this->level)(3), SongTagSource::Ai);
    $this->tagger->add($song, ($this->tag)('House'), SongTagSource::Manual);
    $hidden = SongTag::factory()->hidden()->create();

    $this->get(route('admin.dj.songs.index'))->assertInertia(fn (Assert $page) => $page
        ->where('songs.data.0.tags', [
            ['id' => ($this->tag)('House')->id, 'name' => 'House', 'category' => 'genre', 'source' => 'manual', 'source_label' => 'By hand', 'needs_review' => false],
            ['id' => ($this->level)(3)->id, 'name' => '3', 'category' => 'energy', 'source' => 'ai', 'source_label' => SongTagSource::Ai->label(), 'needs_review' => true],
        ])
        ->where('tagCategories.0.tags', fn ($tags) => $tags->firstWhere('id', $hidden->id)['is_hidden'] === true)
        ->has('tagSources', 3)
    );
});

test('songs can be found by tag, energy, source and having none', function () {
    [$house, $pop] = [($this->tag)('House'), ($this->tag)('Pop')];
    $this->tagger->add($a = ($this->song)('A'), $house, SongTagSource::Manual);
    $this->tagger->add($a, $pop, SongTagSource::Rekordbox);
    $this->tagger->add($a, ($this->level)(2), SongTagSource::Manual);
    $this->tagger->add($b = ($this->song)('B'), $house, SongTagSource::Ai);
    $this->tagger->add($b, ($this->level)(4), SongTagSource::Ai);
    ($this->song)('C');
    // Its only tag was taken off
    $this->tagger->add($d = ($this->song)('D'), $house, SongTagSource::Rekordbox);
    $this->tagger->removeByHand($d, $house);

    expect(($this->titles)(['tags' => [$house->id]]))->toBe(['A', 'B'])
        ->and(($this->titles)(['tags' => [$house->id, $pop->id]]))->toBe(['A'])
        ->and(($this->titles)(['energy' => [2]]))->toBe(['A'])
        ->and(($this->titles)(['energy' => [2, 4]]))->toBe(['A', 'B'])
        ->and(($this->titles)(['tag_source' => 'rekordbox']))->toBe(['A'])
        ->and(($this->titles)(['tag_source' => 'ai']))->toBe(['B'])
        ->and(($this->titles)(['untagged' => 1]))->toBe(['C', 'D']);
});

test('a source only counts for the tags and energy level it gives the song', function () {
    $song = ($this->song)('A');
    $this->tagger->add($song, ($this->level)(5), SongTagSource::Ai);
    $this->tagger->add($song, ($this->level)(2), SongTagSource::Manual);

    // By hand wins, so the AI's level isn't the song's
    expect(($this->titles)(['energy' => [2]]))->toBe(['A'])
        ->and(($this->titles)(['energy' => [5]]))->toBe([])
        ->and(($this->titles)(['tag_source' => 'ai']))->toBe([]);
});

test('the rows counted are the tags shown, whatever mix of sources and removals', function () {
    $sources = SongTagSource::cases();
    $tags = [($this->tag)('House'), ($this->tag)('Pop'), ($this->level)(1), ($this->level)(5)];
    mt_srand(301);

    foreach (range(1, 40) as $number) {
        $song = ($this->song)("Song {$number}");

        foreach ($tags as $tag) {
            foreach ($sources as $source) {
                if (mt_rand(0, 2) === 0) {
                    // Straight into the table, but no more than one level from each source
                    $taken = $tag->category->isSingle() && $song->tagAssignments()->where('source', $source)->where('is_removed', false)
                        ->whereHas('tag', fn ($query) => $query->where('category', $tag->category))->exists();
                    $removed = $source === SongTagSource::Manual && mt_rand(0, 1) === 0;

                    if ($removed || ! $taken) {
                        SongTagAssignment::factory()->create(['canonical_track_id' => $song->id, 'song_tag_id' => $tag->id, 'source' => $source, 'is_removed' => $removed]);
                    }
                }
            }
        }
    }

    $shown = CanonicalTrack::query()->with('tagAssignments.tag')->get()
        ->flatMap(fn (CanonicalTrack $song) => $this->tagger->tagsFor($song)->pluck('id'));

    expect($shown)->not->toBeEmpty()
        ->and(SongTagAssignment::query()->counted()->pluck('id')->sort()->values()->all())->toBe($shown->sort()->values()->all());
});

test('tag filters are validated', function (array $filter, string $error) {
    $this->get(route('admin.dj.songs.index', ['filter' => $filter]))->assertSessionHasErrors($error);
})->with([
    'unknown tag' => [['tags' => [0]], 'filter.tags.0'],
    'energy out of range' => [['energy' => [6]], 'filter.energy.0'],
    'unknown source' => [['tag_source' => 'spotify'], 'filter.tag_source'],
]);

test('tags can be added to several songs at once', function () {
    [$a, $b, $other] = [($this->song)('A'), ($this->song)('B'), ($this->song)('C')];
    $this->tagger->add($b, ($this->level)(1), SongTagSource::Manual);
    $this->tagger->add($b, ($this->tag)('Pop'), SongTagSource::Manual);

    $this->post(route('admin.dj.songs.bulk.tag'), [
        'song_ids' => [$a->id, $b->id],
        'song_tag_ids' => [($this->tag)('House')->id, ($this->level)(4)->id],
    ])->assertRedirect()->assertSessionHas('success', '2 songs tagged.');

    expect(($this->tagsOf)($a))->toBe(['House: manual', '4: manual'])
        ->and(($this->tagsOf)($b))->toEqualCanonicalizing(['House: manual', 'Pop: manual', '4: manual'])
        ->and(($this->tagsOf)($other))->toBe([])
        ->and($a->tagAssignments()->pluck('user_id')->unique()->all())->toBe([$this->user->id]);
});

test('tags can be taken off several songs at once, and stay off', function () {
    [$a, $b] = [($this->song)('A'), ($this->song)('B')];
    $hidden = SongTag::factory()->hidden()->create();
    $this->tagger->add($a, $hidden, SongTagSource::Rekordbox);
    $this->tagger->add($a, ($this->level)(3), SongTagSource::Manual);
    $this->tagger->add($b, ($this->level)(5), SongTagSource::Manual);

    $this->post(route('admin.dj.songs.bulk.untag'), [
        'song_ids' => [$a->id, $b->id],
        'song_tag_ids' => [$hidden->id, ($this->level)(3)->id],
    ])->assertRedirect()->assertSessionHas('success', 'Tags removed from 1 song.');

    // The second song's level is a different one, so it's kept
    expect(($this->tagsOf)($a))->toBe([])
        ->and(($this->tagsOf)($b))->toBe(['5: manual'])
        ->and($a->tagAssignments()->where('is_removed', true)->sole()->song_tag_id)->toBe($hidden->id);
});

test('bulk tagging is validated', function (Closure $tagIds, string $error) {
    $this->post(route('admin.dj.songs.bulk.tag'), ['song_ids' => [($this->song)('A')->id], 'song_tag_ids' => $tagIds->call($this)])->assertSessionHasErrors($error);

    expect(SongTagAssignment::query()->exists())->toBeFalse();
})->with([
    'no tags' => [fn () => [], 'song_tag_ids'],
    'two energy levels' => [fn () => [($this->level)(1)->id, ($this->level)(2)->id], 'song_tag_ids'],
    'a hidden tag' => [fn () => [SongTag::factory()->hidden()->create()->id], 'song_tag_ids.0'],
]);

test('bulk tagging needs the manage permission and the DJ module', function () {
    $data = ['song_ids' => [($this->song)('A')->id], 'song_tag_ids' => [($this->tag)('House')->id]];
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));

    foreach (['tag', 'untag'] as $action) {
        $this->post(route("admin.dj.songs.bulk.{$action}"), $data)->assertForbidden();
    }

    $this->actingAs($this->user);
    tenant()->update(['modules' => [TenantModule::Cms]]);
    $this->post(route('admin.dj.songs.bulk.tag'), $data)->assertNotFound();
});
