<?php

declare(strict_types=1);

namespace App\Services\User;

use App\Helpers\User\DateOfBirth;
use App\Http\Requests\User\RegisterRequest;
use App\Models\User;

class RegisterService
{
    public function register(RegisterRequest $request): User
    {
        $user = new User([
            'email' => $request->email,
            'password' => bcrypt($request->password),
            'first_name' => $request->firstName,
            'last_name' => $request->lastName,
            'date_of_birth' => $this->getDateOfBirth($request),
        ]);

        $user->fillDefaultAttributes();
        $user->save();

        return $user;
    }

    private function getDateOfBirth(RegisterRequest $request): ?string
    {
        $day = $request->getDayOfBirth();
        $month = $request->getMonthOfBirth();
        $year = $request->getYearOfBirth();
        if ($day === null || $month === null || $year === null) {
            return null;
        }

        return DateOfBirth::getDateFormatted($day, $month, $year);
    }
}
