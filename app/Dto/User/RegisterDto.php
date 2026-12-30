<?php

declare(strict_types=1);

namespace App\Dto\User;

use App\Helpers\User\DateOfBirth;
use App\Http\Requests\User\RegisterRequest;

class RegisterDto
{
    private string $email;

    private string $password;

    private string $firstName;

    private string $lastName;

    private ?string $dateOfBirth;

    public function __construct(string $email, string $password, string $firstName, string $lastName, ?string $dateOfBirth)
    {
        $this->email = $email;
        $this->password = $password;
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->dateOfBirth = $dateOfBirth;
    }

    public static function createFromRequest(RegisterRequest $request): self
    {
        return new self(
            $request->getEmail(),
            $request->getPassword(),
            $request->getFirstName(),
            $request->getLastName(),
            DateOfBirth::getDateFormatted($request->getDayOfBirth(), $request->getMonthOfBirth(), $request->getYearOfBirth())
        );
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getDateOfBirth(): ?string
    {
        return $this->dateOfBirth;
    }
}
