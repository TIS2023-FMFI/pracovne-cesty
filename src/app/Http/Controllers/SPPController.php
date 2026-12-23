<?php

namespace App\Http\Controllers;

use App\Enums\SppStatus;
use App\Http\Requests\Spp\SppSymbolRequest;
use App\Models\SppSymbol;
use App\Models\User;
use App\Support\DocumentSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SPPController extends Controller
{
    /**
     * Returning view with spp symbols form
     * Sending all active spp symbols
     */
    public function manage()
    {
        return view('spp.manage', [
            'spp_symbols' => SppSymbol::where('status', SppStatus::ACTIVE)
                ->pluck('spp_symbol', 'id'),
            'deactivated_symbols' => SppSymbol::where('status', SppStatus::DEACTIVATED)
                ->pluck('spp_symbol', 'id'),
            'default_funding_source' => DocumentSettings::current()->value('funding_source'),
            'all_users' => User::select('id', 'first_name', 'last_name', 'academic_degrees')
                ->get()]);
    }

    /**
     * Same as store() in BusinessTrip
     * Validating data
     * Saving new spp symbol in DB
     */
    public function store(SppSymbolRequest $request): RedirectResponse
    {
        $validatedData = $request->validated();

        SppSymbol::create($validatedData);

        return redirect()->route('spp.manage')->with('message', __('ŠPP prvok bol pridaný.'));

    }

    /**
     * Edit Existing SPP Symbol (Fill in Form with Details)
     */
    public function edit($id)
    {
        // Retrieve the selected SPP Symbol
        $sppSymbol = SppSymbol::findOrFail($id);

        return view('spp.manage', [
            'spp_symbols' => SppSymbol::where('status', SppStatus::ACTIVE)
                ->pluck('spp_symbol', 'id'),
            'deactivated_symbols' => SppSymbol::where('status', SppStatus::DEACTIVATED)
                ->pluck('spp_symbol', 'id'),
            'editing_spp' => $sppSymbol, // Pass selected SPP Symbol for editing
            'default_funding_source' => DocumentSettings::current()->value('funding_source'),
            'all_users' => User::select('id', 'first_name', 'last_name', 'academic_degrees')
                ->get(),
        ]);
    }

    public function update(SppSymbolRequest $request, $id): RedirectResponse
    {
        $validatedData = $request->validated();

        // Retrieve and update the SPP symbol
        $sppSymbol = SppSymbol::findOrFail($id);
        $sppSymbol->update($validatedData);

        return redirect()->route('spp.manage')->with('message', __('ŠPP prvok bol úspešne aktualizovaný.'));
    }

    /**
     * Input parameter of type Request and the spp symbol
     * Updating the spp symbols state to deactivated
     */
    public function deactivate(Request $request): RedirectResponse
    {
        $validatedData = $request->validate(['spp' => 'required|exists:spp_symbols,id']);
        SppSymbol::find($validatedData['spp'])->update(['status' => SppStatus::DEACTIVATED]);

        return redirect()->route('spp.manage')->with('message', __('ŠPP prvok bol deaktivovaný.'));
    }

    /**
     * Input parameter of type Request and the spp symbol
     * Updating the spp symbols state to activated
     */
    public function activate(Request $request): RedirectResponse
    {
        $validatedData = $request->validate(['spp' => 'required|exists:spp_symbols,id']);
        SppSymbol::find($validatedData['spp'])->update(['status' => SppStatus::ACTIVE]);

        return redirect()->route('spp.manage')->with('message', __('ŠPP prvok bol aktivovaný.'));
    }
}
