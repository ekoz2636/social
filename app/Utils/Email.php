<?php

declare(strict_types=1);

namespace App\Utils;

class Email
{
    /**
     * Hides the second half of the name and of the first domain part: test@mail.co.uk => te**@ma**.co.uk.
     */
    public static function obfuscateEmail(string $email): ?string
    {
        $parts = explode('@', $email);
        if (\count($parts) !== 2) {
            return null;
        }

        [$name, $domain] = $parts;
        $domainParts = explode('.', $domain, 2);
        $domainParts[0] = self::obfuscate($domainParts[0]);

        return self::obfuscate($name) . '@' . implode('.', $domainParts);
    }

    private static function obfuscate(string $value): string
    {
        $length = \mb_strlen($value);
        $hiddenLength = (int) ceil($length / 2);

        return \mb_substr($value, 0, $length - $hiddenLength) . str_repeat('*', $hiddenLength);
    }
}
