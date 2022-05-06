<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Helpers\User\DateOfBirth;
use App\Http\Requests\User\RegisterRequest;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Exception;
use Illuminate\Support\Facades\Log;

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
    protected function register(RegisterRequest $request)
    {
        if (
            $request->getDayOfBirth() !== null &&
            $request->getMonthOfBirth() !== null &&
            $request->getYearOfBirth() !== null
        ) {
            $dateOfBirth = DateOfBirth::getDateFormatted(
                $request->getDayOfBirth(),
                $request->getMonthOfBirth(),
                $request->getYearOfBirth()
            );
        } else {
            $dateOfBirth = null;
        }

        $user = new User([
            'email' => $request->email,
            'password' => bcrypt($request->password),
            'first_name' => $request->firstName,
            'last_name' => $request->lastName,
            'date_of_birth' => $dateOfBirth,
        ]);

        $user->fillDefaultAttributes();
        $user->save();

        Auth::login($user);

        return redirect($this->redirectTo);
    }
}
