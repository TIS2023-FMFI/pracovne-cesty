<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session of a signed-in user whose account is no longer active, here or in Pritomnost.
 */
class EnsureUserIsActive
{
    public const DEACTIVATED_MESSAGE = 'Váš účet bol deaktivovaný. Obráťte sa na sekretariát.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ($user->isActive() && ! $user->pritomnostUser?->isDisabled())) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('homepage')->with('message', __(self::DEACTIVATED_MESSAGE));
    }
}
