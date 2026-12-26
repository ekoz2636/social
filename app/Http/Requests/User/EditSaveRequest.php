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

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $avatarMimes = \implode(',', Avatar::MIME_TYPES);

        return [
            'firstName' => 'required|string|min:2|max:255',
            'lastName' => 'required|string|max:255',
            /** @var int|null */
            'dayOfBirth' => 'nullable',
            /** @var int|null */
            'monthOfBirth' => 'nullable',
            /** @var int|null */
            'yearOfBirth' => 'nullable',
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
        return $this->string('firstName')->toString();
    }

    public function getLastName(): string
    {
        return $this->string('lastName')->toString();
    }

    public function getAbout(): ?string
    {
        return $this->input('about') !== null ? $this->string('about')->toString() : null;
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

    public function getAvatar(): ?UploadedFile
    {
        $avatar = $this->file('avatar');

        return $avatar instanceof UploadedFile ? $avatar : null;
    }
}
