<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConfirmablePasswordController extends Controller
{
    /**
     * Show the confirm password view.
     *
     * @return View
     */
    public function show(): Factory|\Illuminate\Contracts\View\View
    {
        return view('auth.confirm-password', [
            'needsCode' => (bool) User::current()->ldapOrNull()?->hasTotp(),
        ]);
    }

    /**
     * Confirm the user's password.
     *
     * @return mixed
     */
    public function store(Request $request)
    {
        $ldapUser = User::current()->ldapOrNull();
        $confirmed = $ldapUser?->hasTotp()
            ? $ldapUser->checkPassword($request->string('password').$request->string('code'))
            : Auth::guard('web')->validate([
                'email' => User::current()->email,
                'password' => $request->password,
            ]);

        if (! $confirmed) {
            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }

        $request->session()->put('auth.password_confirmed_at', time());

        return redirect()->intended(RouteServiceProvider::home());
    }
}
