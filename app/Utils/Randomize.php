<?php

declare(strict_types=1);

namespace App\Utils;

class Randomize
{
    public function randWithProbability(float $probability = 0.1, int $length = 10000): bool
    {
        $test = mt_rand(1, $length);

        return $test <= $probability * $length;
    }
}
