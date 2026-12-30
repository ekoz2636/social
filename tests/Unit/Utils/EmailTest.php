<?php

declare(strict_types=1);

namespace Tests\Unit\Utils;

use App\Utils\Email;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EmailTest extends TestCase
{
    #[DataProvider('emails')]
    public function testObfuscateEmail(string $email, string $expected): void
    {
        $this->assertSame($expected, Email::obfuscateEmail($email));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function emails(): array
    {
        return [
            'ordinary' => ['test@example.com', 'te**@exa****.com'],
            'name of one letter' => ['w@example.com', '*@exa****.com'],
            'domain of three parts' => ['test@mail.co.uk', 'te**@ma**.co.uk'],
            'domain without a dot' => ['test@localhost', 'te**@loca*****'],
            'cyrillic name' => ['почта@example.com', 'по***@exa****.com'],
        ];
    }

    /**
     * The "email" rule lets a quoted name with a second @ through.
     */
    public function testObfuscateEmailError(): void
    {
        $this->assertNull(Email::obfuscateEmail('"git@rtuo"@gmail.com'));
    }
}
