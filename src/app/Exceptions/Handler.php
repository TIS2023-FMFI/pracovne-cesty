<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Throwable;

class Handler extends ExceptionHandler
{
    public const LOG_IN_FIRST = 'Na zobrazenie tejto stránky sa najprv prihláste.';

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

        // A link from an e-mail reaches a logged-out traveller: log in first, then go on to the page (QA 13. 12.)
        $this->renderable(static function (UnauthorizedException $e, Request $request) {
            if (Auth::guest() && !$request->expectsJson()) {
                return redirect()->guest(route('homepage'))->with('warning', self::LOG_IN_FIRST);
            }

            return null;
        });
    }
}
