<?php

use App\Enums\Cms\TemplateFieldType;
use App\Enums\Cms\TemplateType;
use App\Models\Cms\Layout;
use App\Models\Cms\Page;
use App\Models\Cms\Template;
use App\Models\Cms\TemplateField;
use App\Services\Authorisation\Enums\CmsPermission;
use App\Services\Cms\Api\ContentPresenter;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->actingAs($this->createUserWithPermissions(CmsPermission::cases()));
});

/**
 * @param  array<string, mixed>  $content
 */
function saveToggledPage(Template $template, array $content): TestResponse
{
    return test()->post(route('admin.cms.pages.store'), [
        'template_id' => $template->id,
        'layout_id' => Layout::factory()->create()->id,
        'name' => 'Work',
        'slug' => 'work',
        'is_enabled' => true,
        'content' => $content,
    ]);
}

/**
 * A page template with a list of projects, each with a title and a featured toggle
 */
function projectsTemplate(): Template
{
    $project = Template::factory()->ofType(TemplateType::Repeater)->create(['slug' => 'project']);
    TemplateField::factory()->for($project)->create(['slug' => 'title', 'order' => 0]);
    TemplateField::factory()->for($project)->toggle()->create(['slug' => 'featured', 'order' => 1]);

    $template = Template::factory()->create(['slug' => 'work']);
    TemplateField::factory()->for($template)->usingTemplate($project)->create(['slug' => 'projects']);

    return $template;
}

describe('the template builder', function () {
    test('a toggle can be added to every type of template, and is never required', function (TemplateType $type) {
        $this->post(route('admin.cms.templates.store'), [
            'name' => 'With toggle',
            'slug' => 'with-toggle',
            'type' => $type->value,
            'fields' => [['type' => 'toggle', 'name' => 'Featured', 'slug' => 'featured', 'is_required' => true]],
        ])->assertSessionHasNoErrors();

        expect(TemplateField::query()->sole())
            ->type->toBe(TemplateFieldType::Toggle)
            ->is_required->toBeFalse();
    })->with(TemplateType::cases());

    test('it\'s told which types can be required', function () {
        $this->get(route('admin.cms.templates.create'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('fieldTypes', fn ($types) => collect($types)->where('canBeRequired', false)->pluck('value')->all() === ['toggle']));
    });
});

describe('content', function () {
    test('on is stored as true, and off isn\'t stored', function (?bool $value, ?bool $stored) {
        $template = Template::factory()->create();
        TemplateField::factory()->for($template)->toggle()->create(['slug' => 'featured']);

        saveToggledPage($template, ['featured' => $value])->assertSessionHasNoErrors();

        $page = Page::query()->sole();

        expect($page->contentValues()['featured'])->toBe($stored)
            ->and($page->content()->count())->toBe($stored === null ? 0 : 1);
    })->with([
        'on' => [true, true],
        'off' => [false, null],
        'blank' => [null, null],
    ]);

    test('only a boolean is accepted', function (mixed $value) {
        $template = Template::factory()->create();
        TemplateField::factory()->for($template)->toggle()->create(['slug' => 'featured']);

        saveToggledPage($template, ['featured' => $value])->assertSessionHasErrors('content.featured');
    })->with(['text' => 'yes', 'a number' => 1, 'a numeric string' => '1', 'a list' => [[true]]]);

    test('off is valid even if the field was marked as required', function () {
        $template = Template::factory()->create();
        TemplateField::factory()->for($template)->toggle()->create(['slug' => 'featured', 'is_required' => true]);

        saveToggledPage($template, [])->assertSessionHasNoErrors();
    });

    test('each repeater row keeps its own', function () {
        saveToggledPage(projectsTemplate(), ['projects' => [
            ['title' => 'One', 'featured' => true],
            ['title' => 'Two', 'featured' => false],
        ]])->assertSessionHasNoErrors();

        expect(Page::query()->sole()->contentValues()['projects'])->toBe([
            ['title' => 'One', 'featured' => true],
            ['title' => 'Two', 'featured' => null],
        ]);
    });

    test('an optional component is only being filled in once its toggle is on', function () {
        $card = Template::factory()->ofType(TemplateType::Component)->create();
        TemplateField::factory()->for($card)->create(['slug' => 'title', 'is_required' => true]);
        TemplateField::factory()->for($card)->toggle()->create(['slug' => 'featured']);

        $template = Template::factory()->create();
        TemplateField::factory()->for($template)->usingTemplate($card)->create(['slug' => 'card']);

        saveToggledPage($template, ['card' => ['title' => '', 'featured' => true]])->assertSessionHasErrors('content.card.title');
        saveToggledPage($template, ['card' => ['title' => '', 'featured' => false]])->assertSessionHasNoErrors();

        expect(Page::query()->sole()->contentValues()['card'])->toBeNull();
    });
});

test('the API returns true or false, never null', function () {
    $template = projectsTemplate();
    TemplateField::factory()->for($template)->toggle()->create(['slug' => 'wide']);

    $present = fn (array $values) => app(ContentPresenter::class)->present($template->fresh('fields'), $values);

    expect($present(['wide' => true])['wide'])->toBeTrue()
        // Nothing saved: it's off, or the field was added after the content
        ->and($present([])['wide'])->toBeFalse()
        // Saved while the field was another type
        ->and($present(['wide' => 'Some text'])['wide'])->toBeFalse()
        ->and($present(['projects' => [['title' => 'One', 'featured' => true], ['title' => 'Two', 'featured' => null], ['title' => 'Three']]])['projects'])->toBe([
            ['title' => 'One', 'featured' => true],
            ['title' => 'Two', 'featured' => false],
            ['title' => 'Three', 'featured' => false],
        ]);
});

test('toggles survive being exported and imported', function () {
    $page = Page::factory()->create(['template_id' => projectsTemplate()->id, 'slug' => 'work']);
    $projects = [['title' => 'One', 'featured' => true], ['title' => 'Two', 'featured' => null]];
    $page->syncContent(['projects' => $projects]);

    $json = $this->getJson(route('admin.cms.pages.export', ['ids' => [$page->id]]))->assertOk()->getContent();
    $page->syncContent([]);

    $this->post(route('admin.cms.import.store'), ['json' => $json, 'overwrite' => ["page/{$page->url->url_full}"]])
        ->assertSessionHasNoErrors();

    expect($page->fresh()->contentValues()['projects'])->toBe($projects);
});
