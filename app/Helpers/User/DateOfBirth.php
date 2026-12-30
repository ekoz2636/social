<?php

declare(strict_types=1);

namespace App\Helpers\User;

use Carbon\Carbon;

class DateOfBirth
{
    public static function getDate(int $day, int $month, int $year): Carbon
    {
        return Carbon::createSafe($year, $month, $day)
            ?? throw new \InvalidArgumentException('Invalid date of birth');
    }

    public static function getDateFormatted(?int $day, ?int $month, ?int $year): ?string
    {
        if ($day === null || $month === null || $year === null) {
            return null;
        }

        return self::getDate($day, $month, $year)->format('Y-m-d');
    }
}
