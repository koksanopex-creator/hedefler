<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Session;

class LocaleC extends Controller
{
    /**
     * Switch application locale.
     */
    public function switch(Request $request, string $locale)
    {
        if (in_array($locale, ['tr', 'en'], true)) {
            Session::put('locale', $locale);
            Cookie::queue('app_locale', $locale, 60 * 24 * 365);
        }

        return redirect()->back();
    }
}

