<?php

namespace App\Enum;

enum Subscription: string
{
    case Free = 'free';
    case Premium = 'premium';
    case Extra = 'extra';
    case Hard = 'hard';

    public function dailyViewLimit(): int
    {
        return match ($this) {
            self::Free => 10,
            self::Premium => 25,
            self::Extra => 50,
            self::Hard => 100,
        };
    }

    public function priceInCents(): int
    {
        return match ($this) {
            self::Free => 0,
            self::Premium => 500,
            self::Extra => 1000,
            self::Hard => 1500,
        };
    }
}
