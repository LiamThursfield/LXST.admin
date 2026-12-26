<?php

use App\Enums\Cms\PublishStatus;
use App\Enums\Cms\TemplateFieldType;
use App\Enums\Cms\TemplateFieldWidth;
use App\Enums\Cms\TemplateType;
use App\Enums\TenantModule;
use App\Models\Cms\Layout;
use App\Models\Cms\Menu;
use App\Models\Cms\Page;
use App\Models\Cms\PageView;
use App\Models\Cms\Redirect;
use App\Models\Cms\SavedComponent;
use App\Models\Cms\Template;
use App\Models\Cms\TemplateField;
use App\Models\Cms\TemplateSection;
use App\Models\Cms\Url;
use App\Services\Authorisation\Enums\CmsPermission;
use Database\Seeders\CmsSeeder;
use Database\Seeders\CrmSeeder;
use Database\Seeders\FileManagerSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    tenant()->update(['modules' => TenantModule::cases()]);
    Storage::fake('file_manager');
    $this->seed(FileManagerSeeder::class);
    $this->seed(CrmSeeder::class);
    $this->seed(CmsSeeder::class);
});

test('the CMS seeder makes templates of every type using every field type', function () {
    expect(Template::query()->pluck('type')->unique()->sort()->values()->all())
        ->toEqualCanonicalizing(TemplateType::cases())
        ->and(TemplateField::query()->pluck('type')->unique()->values()->all())
        ->toEqualCanonicalizing(TemplateFieldType::cases());
});

test('the CMS seeder lays the standard page template out in sections, with half-width fields', function () {
    $template = Template::query()->where('slug', 'standard-page')->sole();
    $fields = $template->fields->keyBy('slug');

    expect($template->sections->pluck('name')->all())->toBe(['Hero', 'Body', 'Features', 'Call to action'])
        ->and($template->sections->last()->is_collapsed)->toBeTrue()
        ->and($fields['hero_image']->section_id)->toBe($template->sections->first()->id)
        ->and($fields['contact_form']->section_id)->toBe($template->sections->last()->id)
        ->and($fields['hero_title']->settings?->width)->toBe(TemplateFieldWidth::Half)
        ->and($fields['hero_title']->settings?->max_length)->toBe(80)
        ->and($fields['body']->settings?->width)->toBeNull();
});

test('the CMS seeder lays the call to action and link components out in sections too, for nested editors', function () {
    $template = Template::query()->where('slug', 'call-to-action')->sole();
    $fields = $template->fields->keyBy('slug');
    $link = Template::query()->where('slug', 'link')->sole();

    expect($template->sections->pluck('name')->all())->toBe(['Message', 'Link'])
        ->and($fields['heading']->section_id)->toBe($template->sections->first()->id)
        ->and($fields['link']->section_id)->toBe($template->sections->last()->id)
        ->and($link->sections->pluck('name')->all())->toBe(['Link', 'Appearance'])
        ->and($link->fields->firstWhere('slug', 'style')->settings?->width)->toBe(TemplateFieldWidth::Half);
});

test('the seeded call to action links to the contact page, so it follows the page and can\'t hold an unsafe URL', function () {
    $template = Template::query()->where('slug', 'call-to-action')->sole();
    $content = Page::query()->where('slug', '')->sole()->contentValues()['call_to_action'];

    expect($template->fields->pluck('slug')->all())->toBe(['heading', 'message', 'link'])
        ->and($content['link']['destination']['page_id'])->toBe(Page::query()->where('slug', 'contact')->value('id'));
});

test('the CMS seeder makes client-style components, used and filled in on a pricing page', function () {
    $template = Template::query()->where('slug', 'pricing-page')->sole();
    $fields = $template->fields->keyBy('slug');
    $content = Page::query()->where('slug', 'pricing')->sole()->contentValues();

    expect($fields['hero']->settings?->template_id)->toBe(Template::query()->where('slug', 'hero-section')->value('id'))
        ->and($fields['price_card']->settings?->template_id)->toBe(Template::query()->where('slug', 'price-card')->value('id'))
        ->and($content['hero']['background_image']['file_id'])->not->toBeNull()
        ->and($content['hero']['heading'])->toBe('Simple, honest pricing')
        ->and($content['price_card']['items'])->toHaveCount(3);
});

test('the CMS seeder makes a list of price cards with their own lists, and a component inside a component', function () {
    $content = Page::query()->where('slug', 'pricing')->sole()->contentValues();

    expect(Template::query()->where('slug', 'pricing-page')->sole()->repeaterLevelsBelow())->toBe(Template::MAX_REPEATER_LEVELS)
        ->and($content['price_card']['link']['label'])->toBe('Check your date')
        ->and($content['price_cards'])->toHaveCount(3)
        ->and($content['price_cards'][0]['card']['items'])->toHaveCount(2)
        ->and($content['price_cards'][0]['card']['link']['label'])->toBe('Book a party')
        ->and($content['price_cards'][1]['card']['link']['destination']['target'])->toBe('_blank');
});

test('the CMS seeder makes a Link component, used in the Hero Section and Price Card, that follows the page it links to', function () {
    $link = Template::query()->where('slug', 'link')->sole();
    $contact = Page::query()->where('slug', 'contact')->sole();
    $content = Page::query()->where('slug', 'pricing')->sole()->contentValues();

    expect($link->fields->pluck('type', 'slug')->all())->toBe([
        'label' => TemplateFieldType::Text,
        'destination' => TemplateFieldType::Link,
        'type' => TemplateFieldType::Select,
        'style' => TemplateFieldType::Select,
    ])
        ->and(Template::query()->where('slug', 'hero-section')->sole()->fields->firstWhere('slug', 'link')->settings->template_id)->toBe($link->id)
        ->and(Template::query()->where('slug', 'price-card')->sole()->fields->firstWhere('slug', 'link')->settings->template_id)->toBe($link->id)
        ->and($content['hero']['link']['destination']['page_id'])->toBe($contact->id);
});

test('the CMS seeder makes pages in every publish status, nested, with their content', function () {
    foreach (PublishStatus::cases() as $status) {
        expect(Url::query()->withStatus($status)->exists())->toBeTrue("No {$status->value} page");
    }

    $home = Page::query()->where('slug', '')->sole();
    $team = Page::query()->where('slug', 'team')->sole();

    expect($home->url->url_full)->toBe('/')
        ->and($team->url->url_full)->toBe('/about/team')
        ->and($home->contentValues())
        ->toHaveKeys(['hero_title', 'body', 'features', 'call_to_action'])
        ->and($home->contentValues()['features'])->toHaveCount(3)
        // Each feature has its own photo, for the repeater rows' thumbnails
        ->and(collect($home->contentValues()['features'])->pluck('image.file_id')->filter()->unique())->toHaveCount(3)
        // One of them is marked as featured, for toggles
        ->and(collect($home->contentValues()['features'])->where('featured', true)->pluck('title')->all())->toBe(['Weddings'])
        ->and($home->contentValues()['body']['html'])->toContain('<p>')
        ->and(Page::query()->where('slug', 'contact')->sole()->contentValues()['contact_form'])->not->toBeNull()
        ->and($home->metadata->title)->toContain('Home');
});

test('the CMS seeder fills layouts and nested menus that link to the seeded pages', function () {
    $main = Menu::query()->where('slug', 'main')->sole();
    $about = $main->menu_items->toCollection()->firstWhere('label', 'About');

    expect(Layout::count())->toBe(2)
        ->and(Layout::query()->where('slug', 'default')->sole()->contentValues()['main_menu'])->toBe($main->id)
        ->and($about->children)->toHaveCount(2)
        ->and($main->pageIds())->toContain(Page::query()->where('slug', 'team')->value('id'))
        ->and(Menu::query()->where('slug', 'footer')->sole()->menu_items->toCollection()->pluck('target')->filter()->values()->all())->toBe(['_blank']);
});

test('the CMS seeder makes a Standard pricing saved component from the price card template', function () {
    $savedComponent = SavedComponent::query()->where('slug', 'standard-pricing')->sole();

    expect($savedComponent->name)->toBe('Standard pricing')
        ->and($savedComponent->template->slug)->toBe('price-card')
        ->and($savedComponent->contentValues()['items'])->toHaveCount(3)
        ->and($savedComponent->contentValues()['link']['label'])->toBe('Check your date')
        ->and($savedComponent->contentValues()['link']['style'])->toBe('secondary')
        ->and($savedComponent->usedBy()->pluck('slug')->sort()->values()->all())->toBe(['pricing', 'private-hire']);
});

test('the CMS seeder makes redirects and a few weeks of page views for the published pages', function () {
    expect(Redirect::query()->where('is_permanent', true)->exists())->toBeTrue()
        ->and(Redirect::query()->where('is_permanent', false)->exists())->toBeTrue()
        ->and(PageView::count())->toBeGreaterThan(100)
        ->and(PageView::query()->min('viewed_at'))->toBeGreaterThanOrEqual(now()->subDays(28)->startOfDay()->toDateTimeString())
        ->and(PageView::query()->whereNotNull('source')->exists())->toBeTrue()
        ->and(PageView::query()->where('url', '/coming-soon')->exists())->toBeFalse();
});

test('the CMS admin pages load with the seeded data, including scheduled and expired dates', function () {
    $this->actingAs($this->createUserWithPermissions([CmsPermission::ViewContent, CmsPermission::ViewStructure]));

    $this->get(route('admin.cms.pages.index'))->assertOk();
    $this->get(route('admin.cms.redirects.index'))->assertOk();
});

test('running the CMS seeder again creates nothing new', function () {
    $counts = fn () => [Template::count(), TemplateSection::count(), TemplateField::count(), Layout::count(), SavedComponent::count(), Menu::count(), Page::count(), Url::count(), Redirect::count(), PageView::count()];
    $first = $counts();

    $this->seed(CmsSeeder::class);

    expect($counts())->toBe($first);
});
