<?php

use App\Enums\Dj\SongTagCategory;
use App\Enums\Dj\SongTagSource;
use App\Enums\TenantModule;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\SongTag;
use App\Models\Dj\SongTagAssignment;
use App\Models\Settings\DjSettings;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Dj\Matching\CanonicalCleaner;
use App\Services\Dj\Tags\SongTagger;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary, DjPermission::ManageLibrary]));
    $this->tagger = app(SongTagger::class);
    $this->tag = fn (string $name, SongTagCategory $category = SongTagCategory::Genre): SongTag => SongTag::query()->where('category', $category)->where('name', $name)->sole();
    /** The song's tags as "name: source", with a question mark for those to check */
    $this->tagsOf = fn (CanonicalTrack $song): array => $this->tagger->tagsFor($song->fresh())
        ->map(fn (SongTagAssignment $row) => "{$row->tag->name}: {$row->source->value}".($row->isAwaitingReview() ? '?' : ''))
        ->all();

    /** A song AI has tagged with House and energy 4, and that has Vocal by hand */
    $this->aiSong = function (string $title = 'Glue'): CanonicalTrack {
        $song = CanonicalTrack::factory()->create(['title' => $title]);
        $this->tagger->add($song, ($this->tag)('House'), SongTagSource::Ai);
        $this->tagger->add($song, ($this->tag)('4', SongTagCategory::Energy), SongTagSource::Ai);
        $this->tagger->add($song, ($this->tag)('Vocal', SongTagCategory::General), SongTagSource::Manual);

        return $song;
    };
});

test('AI tags can be accepted together or one by one, and stay AI tags that AI cannot change', function () {
    [$one, $two] = [($this->aiSong)('One'), ($this->aiSong)('Two')];

    $this->post(route('admin.dj.songs.ai-tags.accept'), ['song_ids' => [$one->id], 'song_tag_ids' => [($this->tag)('House')->id]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'AI tags accepted on 1 song.');
    expect(($this->tagsOf)($one))->toBe(['House: ai', 'Vocal: manual', '4: ai?']);

    $this->post(route('admin.dj.songs.ai-tags.accept'), ['song_ids' => [$one->id, $two->id]])
        ->assertSessionHas('success', 'AI tags accepted on 2 songs.');
    expect(($this->tagsOf)($one))->toBe(['House: ai', 'Vocal: manual', '4: ai'])
        ->and(($this->tagsOf)($two))->toBe(['House: ai', 'Vocal: manual', '4: ai'])
        ->and($this->tagger->add($one, ($this->tag)('5', SongTagCategory::Energy), SongTagSource::Ai))->toBeFalse();
});

test('an AI tag another source hides is not accepted unseen', function () {
    $song = ($this->aiSong)();
    $this->tagger->add($song, ($this->tag)('2', SongTagCategory::Energy), SongTagSource::Rekordbox);

    $this->post(route('admin.dj.songs.ai-tags.accept'), ['song_ids' => [$song->id]])->assertSessionHasNoErrors();
    SongTagAssignment::query()->where('source', SongTagSource::Rekordbox)->delete();

    expect(($this->tagsOf)($song))->toBe(['House: ai', 'Vocal: manual', '4: ai?']);
});

test('accepted AI tags do not protect a song from clean-up', function () {
    $song = CanonicalTrack::factory()->create();
    $this->tagger->add($song, ($this->tag)('House'), SongTagSource::Ai);
    $this->post(route('admin.dj.songs.ai-tags.accept'), ['song_ids' => [$song->id]]);

    app(CanonicalCleaner::class)->run();

    expect($song->fresh())->toBeNull();
});

test('rejected AI tags are taken off and never come back, but accepted ones stay', function () {
    $song = ($this->aiSong)();
    $this->post(route('admin.dj.songs.ai-tags.accept'), ['song_ids' => [$song->id], 'song_tag_ids' => [($this->tag)('House')->id]]);

    $this->post(route('admin.dj.songs.ai-tags.reject'), ['song_ids' => [$song->id]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'AI tags rejected on 1 song.');

    expect(($this->tagsOf)($song))->toBe(['House: ai', 'Vocal: manual'])
        ->and($this->tagger->add($song, ($this->tag)('4', SongTagCategory::Energy), SongTagSource::Ai))->toBeFalse()
        ->and($this->tagger->add($song, ($this->tag)('3', SongTagCategory::Energy), SongTagSource::Ai))->toBeTrue();
});

test('AI tags on chosen songs can be undone, so AI can add them again', function () {
    [$one, $two] = [($this->aiSong)('One'), ($this->aiSong)('Two')];
    $this->post(route('admin.dj.songs.ai-tags.accept'), ['song_ids' => [$one->id], 'song_tag_ids' => [($this->tag)('House')->id]]);

    $this->post(route('admin.dj.songs.ai-tags.undo'), ['song_ids' => [$one->id]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', '1 AI tag undone.');

    expect(($this->tagsOf)($one))->toBe(['House: ai', 'Vocal: manual'])
        ->and(($this->tagsOf)($two))->toBe(['House: ai?', 'Vocal: manual', '4: ai?'])
        ->and($this->tagger->add($one, ($this->tag)('4', SongTagCategory::Energy), SongTagSource::Ai))->toBeTrue();
});

test('undoing leaves a rejected tag rejected', function () {
    $song = ($this->aiSong)();
    $this->post(route('admin.dj.songs.ai-tags.reject'), ['song_ids' => [$song->id]]);

    $this->post(route('admin.dj.songs.ai-tags.undo'), ['all' => true])->assertSessionHas('success', 'No AI tags to undo.');

    expect($this->tagger->add($song, ($this->tag)('House'), SongTagSource::Ai))->toBeFalse();
});

test('every AI tag since a day can be undone, by the DJ\'s own clock', function () {
    app(DjSettings::class)->fill(['default_timezone' => 'America/New_York'])->save();

    // 11pm on 9 June in New York, then half past midnight
    $this->travelTo('2026-06-10 03:00:00');
    $before = ($this->aiSong)('Before');
    $this->travelTo('2026-06-10 04:30:00');
    $after = ($this->aiSong)('After');

    $this->get(route('admin.dj.songs.index'))->assertInertia(fn (Assert $page) => $page
        ->where('uncheckedCount', 2)
        ->where('aiTagDays', [['date' => '2026-06-10', 'tags_count' => 2], ['date' => '2026-06-09', 'tags_count' => 4]]));

    $this->post(route('admin.dj.songs.ai-tags.undo'), ['since' => '2026-06-10'])->assertSessionHas('success', '2 AI tags undone.');
    expect(($this->tagsOf)($before))->toBe(['House: ai?', 'Vocal: manual', '4: ai?'])
        ->and(($this->tagsOf)($after))->toBe(['Vocal: manual']);

    $this->post(route('admin.dj.songs.ai-tags.undo'), ['all' => true]);
    expect(($this->tagsOf)($before))->toBe(['Vocal: manual']);
});

test('songs with AI tags to check can be found', function () {
    $toCheck = ($this->aiSong)('To check');
    $accepted = ($this->aiSong)('Accepted');
    $rejected = ($this->aiSong)('Rejected');
    $this->post(route('admin.dj.songs.ai-tags.accept'), ['song_ids' => [$accepted->id]]);
    $this->post(route('admin.dj.songs.ai-tags.reject'), ['song_ids' => [$rejected->id]]);

    $this->get(route('admin.dj.songs.index', ['filter' => ['ai_unchecked' => 1]]))->assertInertia(fn (Assert $page) => $page
        ->where('uncheckedCount', 1)
        ->has('songs.data', 1)
        ->where('songs.data.0.id', $toCheck->id));
});

test('what to review is validated, so nothing sent undoes nothing', function (string $action, Closure $data, string $error) {
    $song = ($this->aiSong)();

    $this->post(route("admin.dj.songs.ai-tags.{$action}"), $data($song))->assertSessionHasErrors($error);

    expect(($this->tagsOf)($song))->toBe(['House: ai?', 'Vocal: manual', '4: ai?']);
})->with([
    'accept nothing' => ['accept', fn () => [], 'song_ids'],
    'reject nothing' => ['reject', fn () => [], 'song_ids'],
    'undo nothing' => ['undo', fn () => [], 'song_ids'],
    'undo no songs' => ['undo', fn () => ['song_ids' => []], 'song_ids'],
    'undo since a bad day' => ['undo', fn () => ['since' => 'yesterday'], 'since'],
    'undo since an empty day' => ['undo', fn () => ['since' => null], 'since'],
    'undo songs since a day' => ['undo', fn (CanonicalTrack $song) => ['song_ids' => [$song->id], 'since' => '2026-01-01'], 'since'],
    'a song there isn\'t' => ['accept', fn () => ['song_ids' => [0]], 'song_ids.0'],
]);

test('reviewing AI tags needs the manage permission and the DJ module', function (string $action) {
    $song = ($this->aiSong)();
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewLibrary]));

    $this->post(route("admin.dj.songs.ai-tags.{$action}"), ['song_ids' => [$song->id]])->assertForbidden();
    tenant()->update(['modules' => [TenantModule::Cms]]);
    $this->post(route("admin.dj.songs.ai-tags.{$action}"), ['song_ids' => [$song->id]])->assertNotFound();
})->with(['accept', 'reject', 'undo']);
