<?php

namespace App\Http\Controllers;

use App\Enums\Language;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** The language switch in the top bar. */
class LanguageController extends Controller
{
    private const YEAR_IN_MINUTES = 60 * 24 * 365;

    /** Somebody signed in gets mails in the chosen language too, so it is kept in the account. */
    public function __invoke(Request $request, Language $language): RedirectResponse
    {
        $request->user()?->update(['language' => $language]);

        return redirect()->to($this->pageToReturnTo())
            ->withCookie(cookie(Language::COOKIE, $language->value, self::YEAR_IN_MINUTES));
    }

    /** The page of a refused form has the address the form was sent to, which cannot be opened: home instead. */
    private function pageToReturnTo(): string
    {
        $previous = url()->previous(route('homepage'));

        try {
            Route::getRoutes()->match(Request::create($previous));
        } catch (HttpExceptionInterface) {
            return route('homepage');
        }

        return $previous;
    }
}
