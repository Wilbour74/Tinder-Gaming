<?php

namespace App\Enum;

enum AgeRange: string
{
    case EighteenToTwentyFour = '18-24';
    case TwentyFiveToThirtyFour = '25-34';
    case ThirtyFiveToFortyFour = '35-44';
    case FortyFiveAndOver = '45+';

    public function minimumAge(): int
    {
        return match ($this) {
            self::EighteenToTwentyFour => 18,
            self::TwentyFiveToThirtyFour => 25,
            self::ThirtyFiveToFortyFour => 35,
            self::FortyFiveAndOver => 45,
        };
    }

    public function maximumAge(): ?int
    {
        return match ($this) {
            self::EighteenToTwentyFour => 24,
            self::TwentyFiveToThirtyFour => 34,
            self::ThirtyFiveToFortyFour => 44,
            self::FortyFiveAndOver => null,
        };
    }
}
