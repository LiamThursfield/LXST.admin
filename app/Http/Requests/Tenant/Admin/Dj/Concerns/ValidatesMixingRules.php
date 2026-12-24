<?php

namespace App\Http\Requests\Tenant\Admin\Dj\Concerns;

use App\Data\Dj\MixingRules;
use App\Enums\Dj\KeyRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * For requests with mixing rules, either as the whole request or under a key, e.g. "mixing_rules"
 */
trait ValidatesMixingRules
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function mixingRuleRules(string $prefix = ''): array
    {
        return Arr::prependKeysWith([
            'key_rule' => ['required', Rule::enum(KeyRule::class)],
            'key_required' => ['required', 'boolean'],
            'key_shift' => ['required', 'integer', 'between:0,'.MixingRules::MAX_KEY_SHIFT],
            'max_bpm_change' => ['required', 'numeric', 'between:0.5,50'],
            'allow_half_time' => ['required', 'boolean'],
            'play_percent' => ['required', 'integer', 'between:10,100'],
            'play_seconds' => ['nullable', 'integer', 'between:15,1200'],
        ], $prefix);
    }

    /**
     * @return array<string, string>
     */
    protected function mixingRuleAttributes(string $prefix = ''): array
    {
        return Arr::mapWithKeys(
            ['key_rule', 'key_required', 'key_shift', 'max_bpm_change', 'allow_half_time', 'play_percent', 'play_seconds'],
            fn (string $field) => [$prefix.$field => __("dj.setlists.mixing.fields.{$field}")],
        );
    }

    /**
     * @param  array<string, mixed>  $rules  Once validated
     */
    protected function mixingRulesFrom(array $rules): MixingRules
    {
        $playSeconds = $rules['play_seconds'] ?? null;

        return new MixingRules(
            key_rule: KeyRule::from((string) $rules['key_rule']),
            key_required: filter_var($rules['key_required'], FILTER_VALIDATE_BOOLEAN),
            key_shift: (int) $rules['key_shift'],
            max_bpm_change: (float) $rules['max_bpm_change'],
            allow_half_time: filter_var($rules['allow_half_time'], FILTER_VALIDATE_BOOLEAN),
            play_percent: (int) $rules['play_percent'],
            play_seconds: $playSeconds === null ? null : (int) $playSeconds,
        );
    }
}
