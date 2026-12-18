<?php

namespace App\Http\Requests\Tenant\Api\V1\Dj;

use App\Models\Settings\DjSettings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A website listing gigs, e.g. upcoming ones (ends_at_after=now) or past ones (ends_at_before=now,
 * order=desc). Times without an offset are on the DJ's default timezone.
 */
class GigListRequest extends FormRequest
{
    /** The time filters, each a gig's start or end compared with the given time */
    public const array TIME_FILTERS = ['starts_at_before', 'starts_at_after', 'ends_at_before', 'ends_at_after'];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...collect(self::TIME_FILTERS)->mapWithKeys(fn (string $filter) => [$filter => ['nullable', 'date']])->all(),
            'order_by' => ['nullable', Rule::in(['starts_at', 'ends_at'])],
            'order' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /**
     * The time filters given, as instants in UTC
     *
     * @return array<string, CarbonImmutable>
     */
    public function timeFilters(): array
    {
        $timezone = app(DjSettings::class)->default_timezone;

        return collect(self::TIME_FILTERS)
            ->filter(fn (string $filter) => $this->filled($filter))
            ->mapWithKeys(fn (string $filter) => [$filter => CarbonImmutable::parse((string) $this->validated($filter), $timezone)->utc()])
            ->all();
    }

    public function orderBy(): string
    {
        return (string) ($this->validated('order_by') ?? 'starts_at');
    }

    /**
     * @return 'asc'|'desc'
     */
    public function direction(): string
    {
        return $this->validated('order') === 'desc' ? 'desc' : 'asc';
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 20);
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }
}
