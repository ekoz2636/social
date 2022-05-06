<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Dialog;
use Carbon\Carbon;
use Tests\TestCase;

class TimestampsTraitTest extends TestCase
{
    public function testFromDateTime(): void
    {
        $dialog = new Dialog();

        $carbonDate = (new Carbon('2020-06-13 23:59:00'));
        $this->assertEquals('2020-06-13 23:59:00', $dialog->fromDateTime($carbonDate));

        $this->assertEquals('1999-06-01 00:00:00', $dialog->fromDateTime('1999-06-01'));

        $this->assertNull($dialog->fromDateTime(new \DateInterval('P2Y4DT6H8M')));
    }
}
