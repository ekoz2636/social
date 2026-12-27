<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\Factory;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/profile/view';

    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    /**
     * @return Factory|View|RedirectResponse|Redirector
     */
    public function index()
    {
        if (Auth::check()) {
            return redirect($this->redirectTo);
        }

        return view('auth.login');
    }

    /**
     * @return RedirectResponse
     */
    public function authenticate(Request $request)
    {
        $credentials = [
            'email' => \mb_strtolower((string) $request->string('email')),
            'password' => (string) $request->string('password'),
        ];

        if (Auth::attempt($credentials)) {
            return redirect($this->redirectTo);
        }

        return back()->withErrors('Incorrect login or password.');

    }

    /**
     * @return RedirectResponse|Redirector
     */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
