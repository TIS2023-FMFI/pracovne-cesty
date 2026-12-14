<?php

namespace App\Enums;

enum PositionTitle: int
{
    case DEAN = 0;
    case SECRETARY = 1;
    case DAI_CHAIR = 2;
    case FINANCIAL_DIRECTOR = 3;

    /** The role as the secretariat knows it, shown above the function and name in the document settings. */
    public function role(): string
    {
        return match ($this) {
            self::DEAN => 'Dekan',
            self::SECRETARY => 'Tajomník fakulty',
            self::DAI_CHAIR => 'Vedúci katedry',
            self::FINANCIAL_DIRECTOR => 'Rozpočtár',
        };
    }

    /** Where the name is printed. */
    public function printedOn(): string
    {
        return match ($this) {
            self::DEAN => 'Dohoda (externisti).',
            self::SECRETARY => 'Dohoda (externisti); Kontrolný list a Platobný príkaz: vyjadrenie vedúceho zamestnanca.',
            self::DAI_CHAIR => 'Kontrolný list a Platobný príkaz: vedúci zamestnanec.',
            self::FINANCIAL_DIRECTOR => 'Kontrolný list a Platobný príkaz: rozpočtár.',
        };
    }
}
