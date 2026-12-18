<?php

use App\Enums\TenantModule;
use App\Models\Dj\TagSet;
use App\Services\Authorisation\Enums\DjPermission;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs, DjPermission::ManageGigs]));
});

test('tag sets are listed with the default first, then by name', function () {
    TagSet::factory()->create(['name' => 'Wedding']);
    TagSet::factory()->create(['name' => 'Birthday']);
    TagSet::factory()->default()->create(['name' => 'Club night']);

    $this->get(route('admin.dj.tag-sets.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dj/tag-set/Index')
            ->where('tagSets.data.0.name', 'Club night')
            ->where('tagSets.data.0.is_default', true)
            ->where('tagSets.data.1.name', 'Birthday')
            ->where('tagSets.data.2.name', 'Wedding')
            ->where('canCreate', true)
        );
});

test('a tag set is created, with repeated tags left out', function () {
    $this->post(route('admin.dj.tag-sets.store'), [
        'name' => 'Club night',
        'tags' => ['Afro House', 'R&B', 'r&b', 'Hip-Hop'],
        'is_default' => false,
    ])->assertRedirect(route('admin.dj.tag-sets.index'));

    expect(TagSet::sole())
        ->name->toBe('Club night')
        ->tags->toBe(['Afro House', 'R&B', 'Hip-Hop'])
        ->is_default->toBeFalse();
});

test('making a tag set the default stops the old default being one', function () {
    $old = TagSet::factory()->default()->create();
    $new = TagSet::factory()->create(['name' => 'Wedding', 'tags' => ['Pop']]);

    $this->put(route('admin.dj.tag-sets.update', $new), [
        'name' => 'Wedding',
        'tags' => ['Pop', 'Motown'],
        'is_default' => true,
    ])->assertRedirect(route('admin.dj.tag-sets.index'));

    expect($old->fresh()->is_default)->toBeFalse()
        ->and($new->fresh())->is_default->toBeTrue()->tags->toBe(['Pop', 'Motown'])
        ->and(TagSet::defaultTags())->toBe(['Pop', 'Motown']);
});

test('tag sets are validated', function (array $data, string $error) {
    TagSet::factory()->create(['name' => 'Wedding']);

    $this->post(route('admin.dj.tag-sets.store'), [
        'name' => 'Club night',
        'tags' => ['Afro House'],
        'is_default' => false,
        ...$data,
    ])->assertSessionHasErrors($error);
})->with([
    'no name' => [['name' => ''], 'name'],
    'a name another set has' => [['name' => 'Wedding'], 'name'],
    'no tags' => [['tags' => []], 'tags'],
    'too many tags' => [['tags' => array_map(fn (int $n) => "Tag {$n}", range(1, 21))], 'tags'],
    'a tag that is too long' => [['tags' => [str_repeat('a', 41)]], 'tags.0'],
]);

test('a tag set keeps its own name when saved', function () {
    $set = TagSet::factory()->create(['name' => 'Wedding']);

    $this->put(route('admin.dj.tag-sets.update', $set), ['name' => 'Wedding', 'tags' => ['Pop'], 'is_default' => false])
        ->assertSessionHasNoErrors();
});

test('a tag set can be deleted', function () {
    $set = TagSet::factory()->create();

    $this->delete(route('admin.dj.tag-sets.destroy', $set))->assertRedirect();

    expect($set->fresh())->toBeNull();
});

test('users who can only view gigs can see tag sets but not change them', function () {
    $this->actingAs($this->createUserWithPermissions([DjPermission::ViewGigs]));
    $set = TagSet::factory()->create();

    $this->get(route('admin.dj.tag-sets.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canCreate', false));
    $this->get(route('admin.dj.tag-sets.create'))->assertForbidden();
    $this->post(route('admin.dj.tag-sets.store'), [])->assertForbidden();
    $this->get(route('admin.dj.tag-sets.edit', $set))->assertForbidden();
    $this->put(route('admin.dj.tag-sets.update', $set), [])->assertForbidden();
    $this->delete(route('admin.dj.tag-sets.destroy', $set))->assertForbidden();
});

test('tag sets are not found without gig permissions or the DJ module', function () {
    $this->actingAs($this->createUserWithPermissions([]));
    $this->get(route('admin.dj.tag-sets.index'))->assertForbidden();

    tenant()->update(['modules' => [TenantModule::Cms]]);
    $this->get(route('admin.dj.tag-sets.index'))->assertNotFound();
});
