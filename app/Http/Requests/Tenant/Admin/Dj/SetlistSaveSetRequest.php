<?php

namespace App\Http\Requests\Tenant\Admin\Dj;

use App\Data\Dj\MixingRules;
use App\Data\Dj\SetBrief;
use App\Enums\Dj\SongListKind;
use App\Http\Requests\Tenant\Admin\Dj\Concerns\ValidatesMixingRules;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\Gig;
use App\Models\Dj\SongList;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A built set to save, as a new setlist or over the one it was built from
 */
class SetlistSaveSetRequest extends FormRequest
{
    use ValidatesMixingRules;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $setlist = $this->setlist();

        return ($this->user()?->can('create', SongList::class) ?? false)
            && ($setlist === null || $this->user()->can('update', $setlist));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'save_to' => ['required', Rule::in(['new', 'existing'])],
            // The setlist it was built from, if any
            'setlist_id' => ['nullable', 'required_if:save_to,existing', 'integer', Rule::exists(SongList::class, 'id')->where('kind', SongListKind::Setlist)],
            'name' => ['nullable', 'required_if:save_to,new', Rule::string()->max(255)],
            'gig_id' => ['nullable', 'integer', Rule::exists(Gig::class, 'id')],
            'song_ids' => ['required', 'array', 'list', 'max:'.SetBrief::MAX_SONGS * 2],
            'song_ids.*' => ['integer', 'distinct', Rule::exists(CanonicalTrack::class, 'id')],
            'must_play' => ['array', 'list'],
            'must_play.*' => ['integer'],
            // Which copy of a song to use, by song ID
            'copies' => ['array'],
            'copies.*' => ['integer'],
            // Songs on the setlist that aren't in the set, to take off it
            'remove_item_ids' => ['array', 'list'],
            'remove_item_ids.*' => ['integer'],
            // Leaves the setlist's songs as they are, and adds these after them
            'add_to_end' => ['boolean'],
            'mixing_rules' => ['required', 'array'],
            ...$this->mixingRuleRules('mixing_rules.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('dj.setlists.fields.name'),
            'gig_id' => __('dj.setlists.fields.gig'),
            'setlist_id' => __('dj.setlists.builder.fields.setlist_id'),
            'song_ids' => __('dj.setlists.songs'),
            ...$this->mixingRuleAttributes('mixing_rules.'),
        ];
    }

    /**
     * The setlist the set was built from
     */
    public function setlist(): ?SongList
    {
        $id = $this->integer('setlist_id');

        return $id === 0 ? null : SongList::query()->setlists()->find($id);
    }

    public function mixingRules(): MixingRules
    {
        return $this->mixingRulesFrom($this->validated('mixing_rules'));
    }

    /**
     * @return list<int>
     */
    public function ids(string $field): array
    {
        return array_values(array_map(intval(...), $this->validated($field) ?? []));
    }
}
