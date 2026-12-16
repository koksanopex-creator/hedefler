<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Session;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\Response;

class SetLocaleM
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $defaultLocale = config('app.locale', 'tr');
        if (!in_array($defaultLocale, ['tr', 'en'], true)) {
            $defaultLocale = 'tr';
        }

        $locale = Session::get('locale') ?: $request->cookie('app_locale') ?: $defaultLocale;

        if (!in_array($locale, ['tr', 'en'], true)) {
            $locale = $defaultLocale;
        }

        if (!Session::has('locale')) {
            Session::put('locale', $locale);
        }

        App::setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
