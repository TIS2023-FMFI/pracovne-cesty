<?php

namespace App\Http\Requests\Spp;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The form of an SPP symbol, for creating and for editing. An edited symbol may keep its own symbol text.
 */
class SppSymbolRequest extends FormRequest
{
    private const SYMBOL_ROUTE_PARAMETER = 'id';

    public function authorize(): bool
    {
        // The role middleware of the route decides
        return true;
    }

    public function rules(): array
    {
        return [
            'spp_symbol' => 'required|string|max:30|unique:spp_symbols,spp_symbol'.$this->ignoredSymbolId(),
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
            'required' => 'Pole :attribute je povinné.',
            'string' => 'Pole :attribute musí byť reťazec.',
            'max' => 'Pole :attribute môže mať maximálne :max znakov.',
            'unique' => 'Pole :attribute už existuje.',
        ];
        if (! $this->isEditing()) {
            $messages['exists'] = 'Vybrané pole :attribute neexistuje.';
        }

        return $messages;
    }

    public function attributes(): array
    {
        return [
            'spp_symbol' => 'symbol ŠPP',
            'functional_region' => 'funkčná oblasť',
            'financial_centre' => 'finančné centrum',
            'grantee' => 'príjemca',
            'agency' => 'Agentúra',
            'acronym' => 'Akronym projektu',
            'source' => 'zdroj financovania',
        ];
    }

    private function isEditing(): bool
    {
        return $this->route(self::SYMBOL_ROUTE_PARAMETER) !== null;
    }

    private function ignoredSymbolId(): string
    {
        return $this->isEditing() ? ','.$this->route(self::SYMBOL_ROUTE_PARAMETER) : '';
    }
}
