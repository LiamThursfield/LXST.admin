<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Data\Dj\MixingRules;
use App\Http\Requests\Tenant\Admin\Dj\Concerns\ValidatesMixingRules;
use App\Models\Dj\SongList;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * How a setlist's songs should mix into each other, and how much of each is played
 */
class SetlistMixingRulesRequest extends FormRequest
{
    use ValidatesMixingRules;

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
        return $this->mixingRuleRules();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->mixingRuleAttributes();
    }

    public function mixingRules(): MixingRules
    {
        return $this->mixingRulesFrom($this->validated());
    }
}
