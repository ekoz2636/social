<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\RegisterRequest;
use App\Services\User\RegisterService;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;

class RegisterController extends Controller
{
    use RegistersUsers;

    /**
     * Where to redirect users after registration.
     *
     * @var string
     */
    protected $redirectTo = '/profile/view';

    public function __construct()
    {
        $this->middleware('guest');
    }

    /**
     * @return RedirectResponse|Redirector
     */
    protected function register(RegisterRequest $request, RegisterService $registerService)
    {
        $user = $registerService->register($request);
        Auth::login($user);

        return redirect($this->redirectTo);
    }
}
