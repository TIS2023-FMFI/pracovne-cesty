<?php

namespace App\Http\Middleware;

use App\Enums\Language;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/** Shows the page in the language of who asks for it. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale(Language::of($request)->value);

        return $next($request);
    }
}
