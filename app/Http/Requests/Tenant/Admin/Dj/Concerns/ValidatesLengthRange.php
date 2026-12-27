<?php

namespace App\Http\Requests\Tenant\Admin\Dj\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * For requests that narrow tracks or songs down by length, in minutes (see HasDuration::scopeLengthBetween())
 */
trait ValidatesLengthRange
{
    /**
     * @param  string  $prefix  Where the fields are, e.g. `filter.`
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function lengthRangeRules(string $prefix = ''): array
    {
        $min = "{$prefix}duration_min";

        return [
            $min => ['nullable', 'numeric', 'min:0', 'max:600'],
            "{$prefix}duration_max" => ['nullable', 'numeric', 'min:0', 'max:600', Rule::when($this->filled($min), "gte:{$min}")],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function lengthRangeAttributes(string $prefix = ''): array
    {
        return [
            "{$prefix}duration_min" => __('dj.length_range.min'),
            "{$prefix}duration_max" => __('dj.length_range.max'),
        ];
    }
}
