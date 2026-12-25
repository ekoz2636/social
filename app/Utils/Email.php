<?php

declare(strict_types=1);

namespace App\Utils;

class Email
{
    public static function obfuscateEmail(string $email): ?string
    {
        $parts = explode('@', $email);
        if (\count($parts) !== 2) {
            return null;
        }

        $domain = $parts[1];
        $domainParts = explode('.', $domain);
        if (\count($domainParts) !== 2) {
            return null;
        }

        $domainName = $domainParts[0];
        $domainExt = $domainParts[1];

        $name = $parts[0];
        $nameLength = \strlen($name);
        $domainNameLength = \strlen($domainName);

        $nameCharsCountToObfuscate = (int) ceil($nameLength / 2);
        $domainCharsCountToObfuscate = (int) ceil($domainNameLength / 2);

        $obfuscatedName = substr($name, 0, $nameLength - $nameCharsCountToObfuscate) . str_repeat('*', $nameCharsCountToObfuscate);
        $obfuscatedDomain = substr($domain, 0, $domainNameLength - $domainCharsCountToObfuscate) . str_repeat('*', $domainCharsCountToObfuscate) . '.' . $domainExt;

        return $obfuscatedName . '@' . $obfuscatedDomain;
    }
}
