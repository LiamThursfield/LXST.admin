<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Data\Dj\MixingRules;
use App\Enums\Dj\KeyRule;
use App\Models\Dj\SongList;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * How a setlist's songs should mix into each other, and how much of each is played
 */
class SetlistMixingRulesRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $setlist = $this->route('setlist');

        return $setlist instanceof SongList && ($this->user()?->can('update', $setlist) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'key_rule' => ['required', Rule::enum(KeyRule::class)],
            'key_required' => ['required', 'boolean'],
            'key_shift' => ['required', 'integer', 'between:0,'.MixingRules::MAX_KEY_SHIFT],
            'max_bpm_change' => ['required', 'numeric', 'between:0.5,50'],
            'allow_half_time' => ['required', 'boolean'],
            'play_percent' => ['required', 'integer', 'between:10,100'],
            'play_seconds' => ['nullable', 'integer', 'between:15,1200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'key_rule' => __('dj.setlists.mixing.fields.key_rule'),
            'key_required' => __('dj.setlists.mixing.fields.key_required'),
            'key_shift' => __('dj.setlists.mixing.fields.key_shift'),
            'max_bpm_change' => __('dj.setlists.mixing.fields.max_bpm_change'),
            'allow_half_time' => __('dj.setlists.mixing.fields.allow_half_time'),
            'play_percent' => __('dj.setlists.mixing.fields.play_percent'),
            'play_seconds' => __('dj.setlists.mixing.fields.play_seconds'),
        ];
    }

    public function mixingRules(): MixingRules
    {
        return new MixingRules(
            key_rule: KeyRule::from((string) $this->validated('key_rule')),
            key_required: $this->boolean('key_required'),
            key_shift: (int) $this->validated('key_shift'),
            max_bpm_change: (float) $this->validated('max_bpm_change'),
            allow_half_time: $this->boolean('allow_half_time'),
            play_percent: (int) $this->validated('play_percent'),
            play_seconds: $this->validated('play_seconds') === null ? null : (int) $this->validated('play_seconds'),
        );
    }
}
