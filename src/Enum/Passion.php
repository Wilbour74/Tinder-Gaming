<?php

namespace App\Enum;

enum Passion: string
{
    case Sport = 'sport';
    case Music = 'musique';
    case Cinema = 'cinema';
    case Travel = 'voyage';
    case Cooking = 'cuisine';
    case Gaming = 'jeux_video';
    case Reading = 'lecture';
    case Art = 'art';

    public function label(): string
    {
        return match ($this) {
            self::Sport => 'Sport',
            self::Music => 'Musique',
            self::Cinema => 'Cinéma',
            self::Travel => 'Voyage',
            self::Cooking => 'Cuisine',
            self::Gaming => 'Jeux vidéo',
            self::Reading => 'Lecture',
            self::Art => 'Art',
        };
    }
}
