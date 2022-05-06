<?php

declare(strict_types=1);

namespace Tests\Unit\User;

use App\Helpers\User\DateOfBirth;
use Carbon\Carbon;
use Carbon\Exceptions\InvalidDateException;
use Tests\TestCase;

class DateOfBirthTest extends TestCase
{
    public function testGetDate(): void
    {
        $date = DateOfBirth::getDate(1, 1, 1970);
        $this->assertInstanceOf(Carbon::class, $date);
        $this->assertEquals(1, $date->day);
        $this->assertEquals(1, $date->month);
        $this->assertEquals(1970, $date->year);
    }

    public function testGetDateFail(): void
    {
        $this->expectException(InvalidDateException::class);

        DateOfBirth::getDate(9999, 99999, 1970);
        DateOfBirth::getDate(29, 2, 2021);
    }

    /**
     * @depends testGetDate
     */
    public function testGetDateFormatted(): void
    {
        $formatted = DateOfBirth::getDateFormatted(13, 10, 2020);
        $this->assertEquals('2020-10-13', $formatted);
    }

    /**
     * @depends testGetDate
     */
    public function testGetDateFormattedFail(): void
    {
        $this->expectException(InvalidDateException::class);

        DateOfBirth::getDateFormatted(32, 13, 2020);
    }
}
