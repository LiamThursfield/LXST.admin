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
    $this->names = fn (SongTagCategory $category = SongTagCategory::Genre): array => SongTag::query()->where('category', $category)->ordered()->pluck('name')->all();
    $this->tagsOf = fn (CanonicalTrack $song): array => $this->tagger->tagsFor($song->fresh())
        ->map(fn (SongTagAssignment $row) => "{$row->tag->name}: {$row->source->value}")
        ->all();
});

test('tags are listed by category, with how many songs have each', function () {
    $house = ($this->tag)('House');
    [$both, $off] = CanonicalTrack::factory()->count(2)->create()->all();
    // Two sources agreeing is one song, and one taken off is none
    $this->tagger->add($both, $house, SongTagSource::Manual);
    $this->tagger->add($both, $house, SongTagSource::Rekordbox);
    $this->tagger->add($off, $house, SongTagSource::Rekordbox);
    $this->tagger->removeByHand($off, $house);

    $this->get(route('admin.dj.song-tags.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dj/song-tag/Index')
            ->has('categories', count(SongTagCategory::cases()))
            ->where('categories.0.is_fixed', false)
            ->where('categories.0.tags', fn ($tags) => $tags->firstWhere('id', $house->id)['songs_count'] === 1)
            ->where('categories.5.is_fixed', true)
            ->where('canManage', true)
        );
});

test('a tag is added to the end of its category', function () {
    $this->post(route('admin.dj.song-tags.store'), ['category' => 'genre', 'name' => ' Baile Funk '])
        ->assertRedirect()
        ->assertSessionHas('success', __('dj.song_tags.flash.added'));

    expect(($this->names)())->toContain('Baile Funk')
        ->and(collect(($this->names)())->last())->toBe('Baile Funk')
        ->and(($this->tag)('Baile Funk')->match_key)->toBe('bailefunk');
});

test('a name must be new to its category, and have a letter or number', function (string $name, string $error, array $replace = []) {
    SongTag::factory()->hidden()->create(['name' => 'Old Genre']);

    $this->post(route('admin.dj.song-tags.store'), ['category' => 'genre', 'name' => $name])
        ->assertSessionHasErrors(['name' => __("dj.song_tags.errors.{$error}", $replace)]);
})->with([
    'spelt differently' => ['afro-house', 'name_taken', ['name' => 'Afro House', 'category' => 'Genre']],
    'hidden' => ['old genre', 'name_taken_hidden', ['name' => 'Old Genre', 'category' => 'Genre']],
    'only punctuation' => ['!!!', 'name_empty'],
]);

test('the same name can be used in two categories', function () {
    $this->post(route('admin.dj.song-tags.store'), ['category' => 'general', 'name' => 'House'])->assertSessionHasNoErrors();

    expect(($this->names)(SongTagCategory::General))->toContain('House');
});

test('a tag can be renamed, including to another spelling of its own name', function () {
    $tag = ($this->tag)('Afro House');

    $this->patch(route('admin.dj.song-tags.update', $tag), ['name' => 'Afrohouse'])->assertSessionHasNoErrors();
    expect($tag->fresh()->name)->toBe('Afrohouse');

    $this->patch(route('admin.dj.song-tags.update', $tag), ['name' => 'Afro Tech'])->assertSessionHasNoErrors();
    expect($tag->fresh())->name->toBe('Afro Tech')->match_key->toBe('afrotech');

    $this->patch(route('admin.dj.song-tags.update', $tag), ['name' => 'Pop'])->assertSessionHasErrors('name');
});

test('hiding a tag stops it being offered, but songs keep it', function () {
    $song = CanonicalTrack::factory()->create();
    $house = ($this->tag)('House');
    $this->tagger->add($song, $house, SongTagSource::Manual);

    $this->patch(route('admin.dj.song-tags.update', $house), ['is_hidden' => true])->assertSessionHas('success', __('dj.song_tags.flash.hidden', ['name' => 'House']));

    expect($house->fresh()->is_hidden)->toBeTrue()
        ->and(($this->tagsOf)($song))->toBe(['House: manual']);

    $this->patch(route('admin.dj.song-tags.update', $house), ['is_hidden' => false]);

    expect($house->fresh())->is_hidden->toBeFalse()->name->toBe('House');
});

test('tags are put in the order given, with any left out last', function () {
    $before = ($this->names)(SongTagCategory::Moment);
    $first = [($this->tag)($before[2], SongTagCategory::Moment)->id, ($this->tag)($before[0], SongTagCategory::Moment)->id];

    // Another category's tag is ignored
    $this->put(route('admin.dj.song-tags.reorder'), ['category' => 'moment', 'song_tag_ids' => [...$first, ($this->tag)('House')->id]])->assertRedirect();

    expect(($this->names)(SongTagCategory::Moment))->toBe([$before[2], $before[0], $before[1], ...array_slice($before, 3)])
        ->and(($this->tag)('House')->category)->toBe(SongTagCategory::Genre);
});

test('merging gives songs with either tag the kept one, from the same sources', function () {
    $from = SongTag::factory()->create(['name' => 'Afro']);
    $into = ($this->tag)('Afro House');
    [$byHand, $both, $removedKept, $removedMerged, $offBoth] = CanonicalTrack::factory()->count(5)->create()->all();

    $this->tagger->add($byHand, $from, SongTagSource::Manual, $this->user);
    $this->tagger->add($both, $from, SongTagSource::Rekordbox);
    $this->tagger->add($both, $into, SongTagSource::Rekordbox);
    // One was taken off, but the song still has the other
    $this->tagger->add($removedKept, $into, SongTagSource::Rekordbox);
    $this->tagger->removeByHand($removedKept, $into);
    $this->tagger->add($removedKept, $from, SongTagSource::Manual);
    $this->tagger->add($removedMerged, $from, SongTagSource::Rekordbox);
    $this->tagger->removeByHand($removedMerged, $from);
    $this->tagger->add($removedMerged, $into, SongTagSource::Rekordbox);
    // Neither counts, so it stays off
    $this->tagger->add($offBoth, $from, SongTagSource::Rekordbox);
    $this->tagger->removeByHand($offBoth, $from);

    $this->post(route('admin.dj.song-tags.merge', $from), ['into_id' => $into->id])
        ->assertSessionHas('success', __('dj.song_tags.flash.merged', ['name' => 'Afro', 'into' => 'Afro House']));

    expect($from->fresh())->toBeNull()
        ->and(($this->tagsOf)($byHand))->toBe(['Afro House: manual'])
        ->and(($this->tagsOf)($both))->toBe(['Afro House: rekordbox'])
        ->and(($this->tagsOf)($removedKept))->toBe(['Afro House: manual'])
        ->and(($this->tagsOf)($removedMerged))->toBe(['Afro House: rekordbox'])
        ->and(($this->tagsOf)($offBoth))->toBe([])
        ->and($offBoth->tagAssignments()->where('is_removed', true)->sole()->song_tag_id)->toBe($into->id);
});

test('an AI tag checked under either name stays checked after a merge', function () {
    $from = SongTag::factory()->create();
    $into = ($this->tag)('House');
    $song = CanonicalTrack::factory()->create();
    SongTagAssignment::factory()->reviewed()->create(['canonical_track_id' => $song->id, 'song_tag_id' => $from->id]);
    SongTagAssignment::factory()->fromAi()->create(['canonical_track_id' => $song->id, 'song_tag_id' => $into->id]);

    $this->post(route('admin.dj.song-tags.merge', $from), ['into_id' => $into->id])->assertSessionHasNoErrors();

    expect(SongTagAssignment::query()->sole())->song_tag_id->toBe($into->id)->reviewed_at->not->toBeNull();
});

test('a tag can only be merged into another one offered in its category', function (Closure $into) {
    $from = ($this->tag)('House');

    $this->post(route('admin.dj.song-tags.merge', $from), ['into_id' => $into->call($this, $from)])->assertSessionHasErrors('into_id');

    expect($from->fresh())->not->toBeNull();
})->with([
    'itself' => [fn (SongTag $from) => $from->id],
    'another category' => [fn () => SongTag::query()->where('category', SongTagCategory::Mood)->value('id')],
    'hidden' => [fn () => SongTag::factory()->hidden()->create()->id],
    'missing' => [fn () => 0],
]);

test('the energy levels cannot be changed', function () {
    $level = ($this->tag)('3', SongTagCategory::Energy);
    $other = ($this->tag)('4', SongTagCategory::Energy);

    $this->post(route('admin.dj.song-tags.store'), ['category' => 'energy', 'name' => '6'])->assertSessionHasErrors('category');
    $this->patch(route('admin.dj.song-tags.update', $level), ['name' => 'Medium'])->assertUnprocessable();
    $this->patch(route('admin.dj.song-tags.update', $level), ['is_hidden' => true])->assertUnprocessable();
    $this->post(route('admin.dj.song-tags.merge', $level), ['into_id' => $other->id])->assertUnprocessable();
    $this->put(route('admin.dj.song-tags.reorder'), ['category' => 'energy', 'song_tag_ids' => [$other->id]])->assertSessionHasErrors('category');

    expect(SongTag::query()->where('category', SongTagCategory::Energy)->ordered()->pluck('name')->all())->toBe(['1', '2', '3', '4', '5']);
});

test('users who can only view the library see the tags but cannot change them', function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));
    $tag = ($this->tag)('House');

    $this->get(route('admin.dj.song-tags.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->post(route('admin.dj.song-tags.store'), ['category' => 'genre', 'name' => 'New'])->assertForbidden();
    $this->patch(route('admin.dj.song-tags.update', $tag), ['name' => 'New'])->assertForbidden();
    $this->post(route('admin.dj.song-tags.merge', $tag), ['into_id' => ($this->tag)('Pop')->id])->assertForbidden();
    $this->put(route('admin.dj.song-tags.reorder'), ['category' => 'genre', 'song_tag_ids' => [$tag->id]])->assertForbidden();
});

test('the tag list needs the library permission and the DJ module', function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs]));
    $this->get(route('admin.dj.song-tags.index'))->assertForbidden();

    $this->actingAs($this->user);
    tenant()->update(['modules' => [TenantModule::Cms]]);
    $this->get(route('admin.dj.song-tags.index'))->assertNotFound();
    $this->post(route('admin.dj.song-tags.store'), ['category' => 'genre', 'name' => 'New'])->assertNotFound();
});
