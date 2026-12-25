<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Helpers\User\Avatar;
use App\Helpers\User\DateOfBirth;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class EditSaveRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $avatarMimes = \implode(',', Avatar::MIME_TYPES);

        return [
            'firstName' => 'required|string|min:2|max:255',
            'lastName' => 'required|string|max:255',
            'about' => 'nullable|string',
            'avatar' => "nullable|image:allow_svg|mimes:$avatarMimes|max:2048",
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

    public function getFirstName(): string
    {
        return $this->input('firstName');
    }

    public function getLastName(): string
    {
        return $this->input('lastName');
    }

    public function getAbout(): ?string
    {
        return $this->input('about');
    }

    public function getDayOfBirth(): ?int
    {
        return $this->input('dayOfBirth') ? (int) $this->input('dayOfBirth') : null;
    }

    public function getMonthOfBirth(): ?int
    {
        return $this->input('monthOfBirth') ? (int) $this->input('monthOfBirth') : null;
    }

    public function getYearOfBirth(): ?int
    {
        return $this->input('yearOfBirth') ? (int) $this->input('yearOfBirth') : null;
    }

    public function getAvatar(): ?UploadedFile
    {
        return $this->input('avatar');
    }
}
