<?php

namespace App\Http\Controllers;

use App\Enums\PositionTitle;
use App\Models\Staff;
use App\Support\DocumentSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * "Nastavenia dokumentov" (release 1.6): the functionaries (#212) and the organisation details printed on
 * the documents. The set of functions is fixed, each has its place in the templates; only names change.
 */
class DocumentSettingsController extends Controller
{
    public function edit(): View
    {
        return view('document-settings.edit', [
            'staff' => Staff::orderBy('position')->get()->keyBy(fn (Staff $person) => $person->position->value),
            'settings' => DocumentSettings::current(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate(self::rules());

        DB::transaction(static function () use ($validated) {
            foreach ($validated['staff'] as $position => $person) {
                Staff::updateOrCreate(['position' => $position], $person);
            }
            DocumentSettings::store($validated['settings']);
        });

        return redirect()->route('document-settings.edit')->with('message', 'Nastavenia dokumentov boli uložené.');
    }

    private static function rules(): array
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
