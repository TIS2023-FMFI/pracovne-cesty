<?php

namespace App\Http\Controllers;

use App\Enums\Language;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The language switch in the top bar. */
class LanguageController extends Controller
{
    private const YEAR_IN_MINUTES = 60 * 24 * 365;

    /** Somebody signed in gets mails in the chosen language too, so it is kept in the account. */
    public function __invoke(Request $request, Language $language): RedirectResponse
    {
        $request->user()?->update(['language' => $language]);

        return back()->withCookie(cookie(Language::COOKIE, $language->value, self::YEAR_IN_MINUTES));
    }
}
