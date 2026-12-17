<?php

namespace App\Enum;

enum Game: string
{
    case Loto = 'loto';
    case SuperLoto = 'superloto';
    case GrandLoto = 'grandloto';
    case LotoNoel = 'lotonoel';
    case EuroMillions = 'euromillions';
    case EuroDreams = 'eurodreams';
    case Keno = 'keno';
    case Amigo = 'amigo';
    case Crescendo = 'crescendo';

    public function label(): string
    {
        return match ($this) {
            self::Loto => 'Loto',
            self::SuperLoto => 'Super Loto',
            self::GrandLoto => 'Grand Loto',
            self::LotoNoel => 'Loto de Noël',
            self::EuroMillions => 'EuroMillions',
            self::EuroDreams => 'EuroDreams',
            self::Keno => 'Keno',
            self::Amigo => 'Amigo',
            self::Crescendo => 'Crescendo',
        };
    }
}
