<?php

namespace App\Http\Requests\Settings;

use App\Enums\PositionTitle;
use App\Models\Staff;
use App\Support\DocumentSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The functionaries and the organisation details printed on the documents.
 */
class UpdateDocumentSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The role middleware of the route decides
        return true;
    }

    /** The refused number is named, the generic "označený … je neplatný" said nothing (QA 13. 12.). */
    public function messages(): array
    {
        return ['staff.'.Staff::ABSENCE_APPROVER->value.'.personal_id.exists' => __('V Prítomnosti nie je nikto s osobným číslom :input.')];
    }

    /** The labels of the form, so a message names the field the secretariat sees. */
    public function attributes(): array
    {
        $attributes = [];
        foreach (PositionTitle::cases() as $position) {
            $attributes['staff.'.$position->value.'.position_name'] = 'funkcia';
            $attributes['staff.'.$position->value.'.incumbent_name'] = 'meno s titulmi';
        }
        $attributes['staff.'.Staff::ABSENCE_APPROVER->value.'.personal_id'] = __('osobné číslo v Prítomnosti');
        foreach (array_keys(DocumentSettings::FIELDS) as $key) {
            $attributes['settings.'.$key] = DocumentSettings::label($key);
        }

        return $attributes;
    }

    public function rules(): array
    {
        $rules = [];
        foreach (PositionTitle::cases() as $position) {
            $rules['staff.'.$position->value.'.position_name'] = 'required|string|max:100';
            $rules['staff.'.$position->value.'.incumbent_name'] = 'required|string|max:200';
        }
        // Without a number known to Pritomnost nobody would be asked to approve the absences of confirmed trips.
        $rules['staff.'.Staff::ABSENCE_APPROVER->value.'.personal_id'] = 'required|string|max:10|exists:dochadzka.users,personal_id';
        foreach (array_keys(DocumentSettings::FIELDS) as $key) {
            $rules['settings.'.$key] = DocumentSettings::rule($key);
        }

        return $rules;
    }
}
