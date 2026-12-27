<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Helpers\User\DateOfBirth;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * @property string $firstName
 * @property string $lastName
 * @property string $email
 * @property string $password
 * @property string $day_of_birth
 * @property string $month_of_birth
 * @property string $year_of_birth
 */
class RegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Emails are stored in lower case, so a taken email must be searched in lower case too.
     */
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (\is_string($email)) {
            $this->merge(['email' => \mb_strtolower($email)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed'],
            'firstName' => ['required', 'string', 'min:2', 'max:255'],
            'lastName' => ['required', 'string', 'max:255'],
            /** @var int|null */
            'dayOfBirth' => ['nullable'],
            /** @var int|null */
            'monthOfBirth' => ['nullable'],
            /** @var int|null */
            'yearOfBirth' => ['nullable'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $dayOfBirth = $this->getDayOfBirth();
            $monthOfBirth = $this->getMonthOfBirth();
            $yearOfBirth = $this->getYearOfBirth();
            if ($dayOfBirth !== null && $monthOfBirth !== null && $yearOfBirth !== null) {
                $date = DateOfBirth::getDate($dayOfBirth, $monthOfBirth, $yearOfBirth);
                if ($date->gt(Carbon::now())) {
                    $validator->errors()->add('date', 'Date of birth is greater than the current date.');
                }
            }
        });
    }

    public function getDayOfBirth(): ?int
    {
        return $this->get('dayOfBirth') ? $this->integer('dayOfBirth') : null;
    }

    public function getMonthOfBirth(): ?int
    {
        return $this->get('monthOfBirth') ? $this->integer('monthOfBirth') : null;
    }

    public function getYearOfBirth(): ?int
    {
        return $this->get('yearOfBirth') ? $this->integer('yearOfBirth') : null;
    }
}
