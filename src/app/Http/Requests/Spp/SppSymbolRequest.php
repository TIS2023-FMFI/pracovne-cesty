<?php

namespace App\Http\Requests\Spp;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The form of an SPP symbol, for creating and for editing. An edited symbol may keep its own symbol text.
 */
class SppSymbolRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The role middleware of the route decides
        return true;
    }

    public function rules(): array
    {
        return [
            'spp_symbol' => ['required', 'string', 'max:30', Rule::unique('spp_symbols', 'spp_symbol')->ignore($this->route('id'))],
            'functional_region' => 'required|string|max:10',
            'financial_centre' => 'required|string|max:10',
            'grantee' => 'required|exists:users,id',
            'agency' => 'required|max:100',
            'acronym' => 'required|max:10',
            'source' => 'nullable|string|max:10',
        ];
    }

    public function messages(): array
    {
        $messages = [
            'required' => __('Pole :attribute je povinné.'),
            'string' => __('Pole :attribute musí byť reťazec.'),
            'max' => __('Pole :attribute môže mať maximálne :max znakov.'),
            'unique' => __('Pole :attribute už existuje.'),
        ];
        if (! $this->isEditing()) {
            $messages['exists'] = __('Vybrané pole :attribute neexistuje.');
        }

        return $messages;
    }

    public function attributes(): array
    {
        return [
            'spp_symbol' => __('symbol ŠPP'),
            'functional_region' => __('funkčná oblasť'),
            'financial_centre' => __('finančné centrum'),
            'grantee' => __('príjemca'),
            'agency' => __('Agentúra'),
            'acronym' => __('Akronym projektu'),
            'source' => __('zdroj financovania'),
        ];
    }

    private function isEditing(): bool
    {
        return $this->routeIs('spp.update');
    }
}
