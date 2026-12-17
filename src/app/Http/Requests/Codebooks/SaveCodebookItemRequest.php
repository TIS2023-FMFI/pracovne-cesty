<?php

namespace App\Http\Requests\Codebooks;

use App\Enums\Codebook;
use App\Models\Country;
use App\Models\Transport;
use App\Models\TripPurpose;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A new item of a list, or a changed one. An item the application relies on does not change. */
class SaveCodebookItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->item()?->isFixed();
    }

    /** The errors of one item must not show at the others: each form has its own bag. */
    protected function prepareForValidation(): void
    {
        $this->errorBag = self::errorBagOf($this->codebook(), $this->route('item'));
    }

    public static function errorBagOf(Codebook $codebook, int|string|null $itemId): string
    {
        return $codebook->value.'-'.($itemId ?? 'new');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.$this->codebook()->nameMaxLength(),
                Rule::unique($this->codebook()->model(), 'name')->ignore($this->route('item'))],
            'name_en' => 'nullable|string|max:100',
            'user_visible' => 'boolean',
        ];
    }

    public function messages(): array
    {
        return ['name.required' => __('Vyplňte názov.'), 'name.unique' => __('Taká položka v zozname už je.')];
    }

    public function attributes(): array
    {
        return ['name' => __('názov')];
    }

    /** The item to save: the changed one, or a new one. */
    public function filledItem(): Transport|TripPurpose|Country
    {
        $item = $this->item() ?? new ($this->codebook()->model());

        return $item->fill([...$this->safe()->only(['name', 'name_en']), 'user_visible' => $this->boolean('user_visible')]);
    }

    public function codebook(): Codebook
    {
        return $this->route('codebook');
    }

    private function item(): Transport|TripPurpose|Country|null
    {
        return once(fn () => $this->route('item') === null ? null : $this->codebook()->items()->findOrFail($this->route('item')));
    }
}
