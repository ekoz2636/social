<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Helpers\User\DateOfBirth;
use Carbon\Carbon;
use Illuminate\Validation\Validator;

/**
 * The date comes as three separate fields, it is optional: if any of them is empty, there is no date.
 */
trait HasDateOfBirth
{
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $day = $this->getDayOfBirth();
            $month = $this->getMonthOfBirth();
            $year = $this->getYearOfBirth();
            if ($day === null || $month === null || $year === null) {
                return;
            }

            if (!checkdate($month, $day, $year)) {
                $validator->errors()->add('date', 'Date of birth is invalid.');

                return;
            }

            if (DateOfBirth::getDate($day, $month, $year)->gt(Carbon::now())) {
                $validator->errors()->add('date', 'Date of birth is greater than the current date.');
            }
        });
    }

    public function getDayOfBirth(): ?int
    {
        return $this->input('dayOfBirth') ? $this->integer('dayOfBirth') : null;
    }

    public function getMonthOfBirth(): ?int
    {
        return $this->input('monthOfBirth') ? $this->integer('monthOfBirth') : null;
    }

    public function getYearOfBirth(): ?int
    {
        return $this->input('yearOfBirth') ? $this->integer('yearOfBirth') : null;
    }
}
