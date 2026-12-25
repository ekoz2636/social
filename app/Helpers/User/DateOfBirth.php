<?php

declare(strict_types=1);

namespace App\Helpers\User;

use Carbon\Carbon;

class DateOfBirth
{
    public static function getFormat(): string
    {
        return 'Y-m-d';
    }

    public static function getDate(int $day, int $month, $year): Carbon
    {
        return Carbon::createSafe($year, $month, $day);
    }

    public static function getDateFormatted(int $day, int $month, $year): string
    {
        return self::getDate($day, $month, $year)->format(self::getFormat());
    }
}
