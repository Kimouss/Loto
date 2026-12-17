<?php

namespace App\Enum;

/**
 * The value is the name of the folder holding the files of the country.
 */
enum Country: string
{
    case France = 'france';
    case Germany = 'allemagne';
    case Australia = 'australie';
    case Austria = 'autriche';
    case Belgium = 'belgique';
    case Finland = 'finlande';
    case Hungary = 'hongrie';
    case Italy = 'italie';
    case Norway = 'norvege';
    case Poland = 'pologne_non_officiel';
    case Slovakia = 'slovaquie';
    case Czechia = 'tchequie';
    case NorthCarolina = 'usa_caroline_du_nord';
    case NewYork = 'usa_new_york';
    case Texas = 'usa_texas';

    public function label(): string
    {
        return match ($this) {
            self::France => 'France',
            self::Germany => 'Allemagne',
            self::Australia => 'Australie',
            self::Austria => 'Autriche',
            self::Belgium => 'Belgique',
            self::Finland => 'Finlande',
            self::Hungary => 'Hongrie',
            self::Italy => 'Italie',
            self::Norway => 'Norvège',
            self::Poland => 'Pologne (non officiel)',
            self::Slovakia => 'Slovaquie',
            self::Czechia => 'Tchéquie',
            self::NorthCarolina => 'Caroline du Nord',
            self::NewYork => 'New York',
            self::Texas => 'Texas',
        };
    }
}
