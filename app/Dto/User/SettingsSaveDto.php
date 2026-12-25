<?php

declare(strict_types=1);

namespace App\Dto\User;

use App\Http\Requests\User\SettingsSaveRequest;

class SettingsSaveDto
{
    private string $email;

    private int $visibilityMode;

    public function __construct(string $email, int $visibilityMode)
    {
        $this->email = $email;
        $this->visibilityMode = $visibilityMode;
    }

    public static function createFromRequest(SettingsSaveRequest $request): self
    {
        return new self($request->string('email')->toString(), $request->integer('visibilityMode'));
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getVisibilityMode(): int
    {
        return $this->visibilityMode;
    }
}
