<?php

namespace App\Services\Cms;

use App\Data\Cms\MenuItemData;
use App\Enums\Cms\TemplateFieldType;
use App\Enums\Crm\OrganisationUnitType;
use App\Enums\TenantModule;
use App\Models\Catalogue\Catalogue;
use App\Models\Cms\SavedComponent;
use App\Models\Cms\Template;
use App\Models\Cms\TemplateField;
use App\Models\Crm\Form;
use App\Models\Crm\OrganisationUnit;
use App\Models\FileManager\File;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

/**
 * Builds the validation rules for content (keyed by field slug, under `content.`) from a
 * template's fields, respecting each field's required flag and settings
 */
class ContentRules
{
    /**
     * Text fields with no maximum set still fit in a normal string column's worth
     */
    public const int DEFAULT_TEXT_MAX_LENGTH = 255;

    /**
     * Text areas with no maximum set are kept to a sensible size
     */
    public const int DEFAULT_TEXTAREA_MAX_LENGTH = 65535;

    /**
     * Component and repeater templates, with their fields, by id
     *
     * @var array<int, Template|null>
     */
    protected array $nestedTemplates = [];

    /**
     * Each saved component's template id, by saved component id
     *
     * @var array<int, int>|null
     */
    protected ?array $savedComponentTemplateIds = null;

    /**
     * A saved component's own content can't use other saved components
     */
    protected bool $allowsSavedComponents = true;

    public function __construct(protected RichText $richText) {}

    public function withoutSavedComponents(): static
    {
        $this->allowsSavedComponents = false;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $data  The request data, for the repeater rows to validate and to tell whether an
     *                                      optional component is being filled in
     * @return array<string, list<mixed>>
     */
    public function rules(Template $template, string $prefix = 'content', array $data = []): array
    {
        return [$prefix => ['nullable', 'array'], ...$this->fieldsRules($template, $prefix, $data)];
    }

    /**
     * The template a component or repeater field uses, with its fields
     */
    public function nestedTemplate(TemplateField $field): ?Template
    {
        $id = $field->settings?->template_id;

        if ($id === null) {
            return null;
        }

        return $this->nestedTemplates[$id] ??= Template::query()->with('fields')->find($id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, list<mixed>>
     */
    protected function fieldsRules(Template $template, string $prefix, array $data, bool $optional = false): array
    {
        $rules = [];

        foreach ($template->fields as $field) {
            $rules = [...$rules, ...$this->fieldRules($field, "{$prefix}.{$field->slug}", $data, $optional)];
        }

        return $rules;
    }

    /**
     * The fields' names, so messages say e.g. "The Hero title field is required". Fields inside
     * components and repeater rows are named after their parent, e.g. "Slides Title".
     *
     * @return array<string, string>
     */
    public function attributes(Template $template, string $prefix = 'content', string $parentName = ''): array
    {
        $attributes = [];

        foreach ($template->fields as $field) {
            $key = "{$prefix}.{$field->slug}";
            $name = trim("{$parentName} {$field->name}");

            $attributes[$key] = $name;
            // Image fields are validated by their file and alt text
            $attributes["{$key}.file_id"] = $name;
            $attributes["{$key}.alt"] = __('cms.content.image.alt_attribute', ['field' => $name]);
            $attributes["{$key}.".SavedComponent::REFERENCE_KEY] = $name;
            // Link fields are validated by where they go
            foreach (['link_type', 'page_id', 'url', 'target'] as $linkKey) {
                $attributes["{$key}.{$linkKey}"] = $name;
            }

            $nested = in_array($field->type, [TemplateFieldType::Component, TemplateFieldType::Repeater], true)
                ? $this->nestedTemplate($field)
                : null;

            if ($nested !== null) {
                $nestedPrefix = $field->type === TemplateFieldType::Repeater ? "{$key}.*" : $key;
                $attributes = [...$attributes, ...$this->attributes($nested, $nestedPrefix, $name)];
            }
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  bool  $optional  Whether the field is inside an optional component that's been left empty,
     *                          so none of its fields are required
     * @return array<string, list<mixed>>
     */
    protected function fieldRules(TemplateField $field, string $key, array $data, bool $optional = false): array
    {
        $required = $field->is_required && ! $optional ? 'required' : 'nullable';
        $settings = $field->settings;

        return match ($field->type) {
            TemplateFieldType::Text => [$key => [$required, 'string', 'max:'.($settings->max_length ?? self::DEFAULT_TEXT_MAX_LENGTH)]],
            TemplateFieldType::Textarea => [$key => [$required, 'string', 'max:'.($settings->max_length ?? self::DEFAULT_TEXTAREA_MAX_LENGTH)]],
            TemplateFieldType::Number => [$key => array_values(array_filter([
                $required,
                'numeric',
                $settings?->min !== null ? 'min:'.$settings->min : null,
                $settings?->max !== null ? 'max:'.$settings->max : null,
            ]))],
            // One of the field's options. A default counts as filled in, as the site gets it when nothing's chosen.
            TemplateFieldType::Select => [$key => [
                $settings?->default === null ? $required : 'nullable',
                'string',
                Rule::in(array_column($settings->options ?? [], 'value')),
            ]],
            // Off is a valid answer, so it's never required
            TemplateFieldType::Toggle => [$key => ['nullable', 'boolean:strict']],
            // Sent as {json, html}; only the JSON is used, and the HTML is rebuilt from it
            TemplateFieldType::Wysiwyg => [$key => [$required, 'array', $this->richTextRule($field)]],
            // Sent as {file_id, alt}
            TemplateFieldType::Image => [
                $key => ['nullable', 'array'],
                "{$key}.file_id" => [
                    $required,
                    'integer',
                    Rule::exists(File::class, 'id')->where(fn (Builder $query) => $query->where('mime_type', 'like', 'image/%')),
                ],
                "{$key}.alt" => ['nullable', 'string', 'max:255'],
            ],
            // Sent as {link_type, page_id, url, target}
            TemplateFieldType::Link => $this->linkRules($key, $required, data_get($data, $key)),
            // An object of the component template's fields, or a reference to a saved component, which
            // has its own content so its fields aren't checked here. An optional component only needs
            // its required fields once something in it has been filled in.
            TemplateFieldType::Component => $this->nestedRules($field, $key, function (Template $template) use ($field, $key, $data, $required, $optional) {
                $reference = $this->referenceRules($template, $key, data_get($data, $key));

                if ($reference !== null) {
                    return [$key => [$required, 'array'], ...$reference];
                }

                $isEmpty = $optional || (! $field->is_required && ! $this->hasValues(data_get($data, $key)));

                return [$key => [$required, 'array'], ...$this->fieldsRules($template, $key, $data, $isEmpty)];
            }),
            // A list of rows, each an object of the repeater template's fields
            TemplateFieldType::Repeater => $this->nestedRules($field, $key, fn (Template $template) => [
                $key => array_values(array_filter([
                    $field->is_required && ! $optional ? 'required' : 'nullable',
                    'array',
                    'list',
                    $settings?->min_items !== null && ! $optional ? 'min:'.$settings->min_items : null,
                    $settings?->max_items !== null ? 'max:'.$settings->max_items : null,
                ])),
                ...$this->rowsRules($template, $key, $data, $optional),
            ]),
            // A menu's id
            TemplateFieldType::CmsMenu => [$key => [$required, 'integer', Rule::exists('cms_menus', 'id')]],
            // A CRM form's id. Without the CRM module the field is hidden, so its value is kept as it is.
            TemplateFieldType::CrmForm => $this->crmEnabled()
                ? [$key => [$required, 'integer', Rule::exists(Form::class, 'id')->whereNull('deleted_at')]]
                : [$key => ['nullable', 'integer']],
            // An organisation unit's id, of the type set in the field's settings if there is one
            TemplateFieldType::CrmOrganisationUnit => $this->crmEnabled()
                ? [$key => [
                    $required,
                    'integer',
                    Rule::exists(OrganisationUnit::class, 'id')->when(
                        $settings?->organisation_unit_type,
                        fn ($rule, string $type) => $rule->where('type', $type),
                    ),
                ]]
                : [$key => ['nullable', 'integer']],
            // A location's id, whose opening hours the page shows
            TemplateFieldType::CrmOpeningHours => $this->crmEnabled()
                ? [$key => [$required, 'integer', Rule::exists(OrganisationUnit::class, 'id')->where('type', OrganisationUnitType::Location->value)]]
                : [$key => ['nullable', 'integer']],
            // A catalogue's id. Without the Catalogue module the field is hidden, so its value is kept as it is.
            TemplateFieldType::Catalogue => $this->moduleEnabled(TenantModule::Catalogue)
                ? [$key => [$required, 'integer', Rule::exists(Catalogue::class, 'id')]]
                : [$key => ['nullable', 'integer']],
        };
    }

    /**
     * Whichever of a page or a URL the link uses. Only needed if the field's required, or it's being
     * filled in.
     *
     * @return array<string, list<mixed>>
     */
    protected function linkRules(string $key, string $required, mixed $value): array
    {
        $destination = $required === 'required' || $this->linkDestination($value) !== null ? 'required' : 'nullable';
        $isPage = is_array($value) && ($value['link_type'] ?? null) === MenuItemData::LINK_PAGE;

        return [
            $key => [$required, 'array'],
            "{$key}.link_type" => [$destination, Rule::in([MenuItemData::LINK_PAGE, MenuItemData::LINK_URL])],
            ...($isPage
                ? ["{$key}.page_id" => [$destination, 'integer', Rule::exists('cms_pages', 'id')]]
                : ["{$key}.url" => [$destination, 'string', 'max:255', self::safeUrlRule()]]),
            "{$key}.target" => ['nullable', Rule::in(['_self', '_blank'])],
        ];
    }

    /**
     * The page or URL a link's value goes to, whichever it uses
     */
    public function linkDestination(mixed $value): int|string|null
    {
        if (! is_array($value)) {
            return null;
        }

        return match ($value['link_type'] ?? null) {
            MenuItemData::LINK_PAGE => is_numeric($value['page_id'] ?? null) ? (int) $value['page_id'] : null,
            MenuItemData::LINK_URL => filled($value['url'] ?? null) ? trim((string) $value['url']) : null,
            default => null,
        };
    }

    /**
     * Links typed in must be http(s), mailto, tel, a path on the site or an anchor, which rules out
     * the likes of `javascript:`
     */
    public static function safeUrlRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $url = trim((string) $value);
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

            $isSafe = (str_starts_with($url, '/') && ! str_starts_with($url, '//'))
                || str_starts_with($url, '#')
                || in_array($scheme, ['http', 'https', 'mailto', 'tel'], true);

            if (! $isSafe) {
                $fail(__('cms.menus.validation.url'));
            }
        };
    }

    /**
     * The rules for a component's value that's a reference to a saved component of its template, or
     * null if it isn't one
     *
     * @return array<string, list<mixed>>|null
     */
    protected function referenceRules(Template $template, string $key, mixed $value): ?array
    {
        $referenceKey = "{$key}.".SavedComponent::REFERENCE_KEY;

        if (! $this->allowsSavedComponents) {
            return SavedComponent::referencedId($value) === null ? null : [
                $referenceKey => [fn (string $attribute, mixed $id, Closure $fail) => $fail(__('cms.saved_components.validation.no_references'))],
            ];
        }

        return ! SavedComponent::isReference($value) ? null : [
            $referenceKey => ['required', function (string $attribute, mixed $id, Closure $fail) use ($template): void {
                $this->savedComponentTemplateIds ??= SavedComponent::query()->pluck('template_id', 'id')->all();

                if (! is_numeric($id) || ($this->savedComponentTemplateIds[(int) $id] ?? null) !== $template->id) {
                    $fail(__('cms.saved_components.validation.reference_invalid'));
                }
            }],
        ];
    }

    /**
     * Each row's rules, under its own key (e.g. `content.slides.0.title`) rather than a wildcard, so
     * whether an optional component in a row is empty is decided for that row alone. Anything that
     * isn't a list of rows fails the repeater's own rules.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, list<mixed>>
     */
    protected function rowsRules(Template $template, string $key, array $data, bool $optional): array
    {
        $rows = data_get($data, $key);

        if (! is_array($rows) || ! array_is_list($rows)) {
            return [];
        }

        $rules = [];

        foreach (array_keys($rows) as $index) {
            $rules["{$key}.{$index}"] = ['array'];
            $rules += $this->fieldsRules($template, "{$key}.{$index}", $data, $optional);
        }

        return $rules;
    }

    /**
     * Rules for a component or repeater, or a failure if its template has gone
     *
     * @param  Closure(Template): array<string, list<mixed>>  $rules
     * @return array<string, list<mixed>>
     */
    protected function nestedRules(TemplateField $field, string $key, Closure $rules): array
    {
        $template = $this->nestedTemplate($field);

        return $template === null ? [$key => ['prohibited']] : $rules($template);
    }

    /**
     * CRM fields only offer (and check) forms and units while the tenant has the CRM module
     */
    protected function crmEnabled(): bool
    {
        return $this->moduleEnabled(TenantModule::Crm);
    }

    protected function moduleEnabled(TenantModule $module): bool
    {
        return tenant()?->hasModule($module) ?? false;
    }

    /**
     * Whether a component's value has anything filled in
     */
    public function hasValues(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if ($this->hasValues($item)) {
                    return true;
                }
            }

            return false;
        }

        return $value !== null && $value !== '' && $value !== false;
    }

    /**
     * The document must be one the editor could have produced, with safe URLs, and not be blank
     * when the field is required
     */
    protected function richTextRule(TemplateField $field): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($field): void {
            $document = is_array($value) ? ($value['json'] ?? null) : null;

            foreach ($this->richText->problems($document) as $problem) {
                $fail($problem);
            }

            if ($field->is_required && is_array($document) && $this->richText->isEmpty($document)) {
                $fail(__('validation.required', ['attribute' => $field->name]));
            }
        };
    }
}
