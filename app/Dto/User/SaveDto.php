<?php

declare(strict_types=1);

namespace App\Dto\User;

use App\Helpers\User\DateOfBirth;
use App\Http\Requests\User\EditSaveRequest;
use Illuminate\Http\UploadedFile;

class SaveDto
{
    private string $firstName;

    private string $lastName;

    private ?string $about;

    private ?int $dayOfBirth;

    private ?int $monthOfBirth;

    private ?int $yearOfBirth;

    private ?UploadedFile $avatar;

    public function __construct(
        string $firstName,
        string $lastName,
        ?string $about,
        ?int $dayOfBirth,
        ?int $monthOfBirth,
        ?int $yearOfBirth,
        ?UploadedFile $avatar
    ) {
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->about = $about;
        $this->dayOfBirth = $dayOfBirth;
        $this->monthOfBirth = $monthOfBirth;
        $this->yearOfBirth = $yearOfBirth;
        $this->avatar = $avatar;
    }

    public static function createFromRequest(EditSaveRequest $request): self
    {
        return new self(
            $request->getFirstName(),
            $request->getLastName(),
            $request->getAbout(),
            $request->getDayOfBirth(),
            $request->getMonthOfBirth(),
            $request->getYearOfBirth(),
            $request->file('avatar')
        );
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getAbout(): ?string
    {
        return $this->about;
    }

    public function getDateOfBirth(): ?string
    {
        if (
            isset($this->dayOfBirth) &&
            isset($this->monthOfBirth) &&
            isset($this->yearOfBirth)
        ) {
            return DateOfBirth::getDateFormatted($this->dayOfBirth, $this->monthOfBirth, $this->yearOfBirth);
        }

        return null;
    }

    public function getAvatar(): ?UploadedFile
    {
        return $this->avatar;
    }
}