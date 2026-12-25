<?php

declare(strict_types=1);

namespace App\Dto\User;

use Illuminate\Http\Request;

class SettingsSaveDto
{
    private string $email;

    private int $visibilityMode;

    public function __construct(string $email, int $visibilityMode)
    {
        $this->email = $email;
        $this->visibilityMode = $visibilityMode;
    }

    public static function createFromRequest(Request $request): self
    {
        return new self($request->get('email'), (int) $request->get('visibilityMode'));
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
