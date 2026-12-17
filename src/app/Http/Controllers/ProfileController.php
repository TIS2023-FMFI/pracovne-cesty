<?php

namespace App\Http\Controllers;

use App\Enums\Language;
use App\Http\Requests\Users\ChangeLoginRequest;
use App\Http\Requests\Users\UpdateProfileRequest;
use App\Models\TripPreferences;
use App\Services\PritomnostGateway;
use App\ViewModels\TripFormOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The person's own data, what their new trips start with, and their login. */
class ProfileController extends Controller
{
    public function edit(Request $request, PritomnostGateway $pritomnost): View
    {
        $person = $request->user();

        return view('profile.edit', [
            'person' => $person,
            'preferences' => $person->tripPreferences ?? new TripPreferences,
            'options' => TripFormOptions::forNewTrip($person),
            'isKeptByPritomnost' => $pritomnost->keepsAccountOf($person),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        DB::transaction(static function () use ($request) {
            $request->user()->update($request->personalData() + ['language' => $request->language()]);
            $request->user()->tripPreferences()->updateOrCreate([], $request->tripPreferences());
        });

        App::setLocale(($request->language() ?? Language::of($request))->value);

        // The choice in the account replaces the one made by the switch
        return redirect()->route('profile.edit')->with('message', __('Profil bol uložený.'))->withoutCookie(Language::COOKIE);
    }

    public function changeLogin(ChangeLoginRequest $request): RedirectResponse
    {
        $person = $request->user()->fill(['email' => $request->validated('email')]);
        if ($request->newPassword() !== null) {
            // A new token ends the logins remembered with the old password
            $person->fill(['password' => Hash::make($request->newPassword())])->setRememberToken(Str::random(60));
        }
        $person->save();

        return redirect()->route('profile.edit')->with('message', __('Prihlasovacie údaje boli zmenené.'));
    }
}
