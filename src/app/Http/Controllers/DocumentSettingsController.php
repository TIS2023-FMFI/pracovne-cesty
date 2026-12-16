<?php

namespace App\Http\Controllers;

use App\Http\Requests\Settings\UpdateDocumentSettingsRequest;
use App\Models\Staff;
use App\Support\DocumentSettings;
use Illuminate\Http\RedirectResponse;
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

    public function update(UpdateDocumentSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(static function () use ($validated) {
            foreach ($validated['staff'] as $position => $person) {
                Staff::updateOrCreate(['position' => $position], $person);
            }
            DocumentSettings::store($validated['settings']);
        });

        return redirect()->route('document-settings.edit')->with('message', __('Nastavenia dokumentov boli uložené.'));
    }
}
