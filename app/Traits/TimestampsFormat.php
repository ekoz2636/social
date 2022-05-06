<?php

declare(strict_types=1);

namespace App\Traits;

use Carbon\Carbon;

trait TimestampsFormat
{
    public function getDateFormat(): string
    {
        return Carbon::DEFAULT_TO_STRING_FORMAT;
    }

    public function fromDateTime($value): ?string
    {
        if ($value instanceof \DateTime) {
            return $value->format($this->getDateFormat());
        }

        if (\is_string($value)) {
            return (new Carbon($value))->format($this->getDateFormat());
        }

        return null;
    }
}