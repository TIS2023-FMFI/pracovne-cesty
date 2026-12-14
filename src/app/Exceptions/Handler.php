<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Throwable;

class Handler extends ExceptionHandler
{
    public const LOG_IN_FIRST = 'Na zobrazenie tejto stránky sa najprv prihláste.';

    public const LOGIN_EXPIRED_FORM_KEPT = 'Platnosť prihlásenia vypršala a formulár sa neodoslal. Prihláste sa znova; '
        .'rozpísané údaje Vám formulár ponúkne obnoviť, prílohu treba vybrať znova.';

    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // A change the state of the trip does not allow is told as an error of the form (field `state`)
        $this->map(TripStateNotAllowed::class,
            static fn (TripStateNotAllowed $e) => ValidationException::withMessages([TripStateNotAllowed::FIELD => $e->getMessage()]));

        // A link from an e-mail reaches a logged-out traveller: log in first, then go on to the page (QA 13. 12.)
        // A form sent after the login expired: say so and come back to the form, where the draft is offered (2D.1)
        $this->renderable(static function (UnauthorizedException $e, Request $request) {
            if (Auth::guest() && ! $request->expectsJson()) {
                $warning = $request->isMethod('GET') ? self::LOG_IN_FIRST : self::LOGIN_EXPIRED_FORM_KEPT;

                return redirect()->guest(route('homepage'))->with('warning', $warning);
            }

            return null;
        });
    }
}
