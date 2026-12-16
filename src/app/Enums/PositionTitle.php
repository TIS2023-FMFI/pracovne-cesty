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
            self::DEAN => __('Dekan'),
            self::SECRETARY => __('Tajomník fakulty'),
            self::DAI_CHAIR => __('Vedúci katedry'),
            self::FINANCIAL_DIRECTOR => __('Rozpočtár'),
        };
    }

    /** Where the name is printed. */
    public function printedOn(): string
    {
        return match ($this) {
            self::DEAN => __('Dohoda (externisti).'),
            self::SECRETARY => __('Dohoda (externisti); Kontrolný list a Platobný príkaz: vyjadrenie vedúceho zamestnanca.'),
            self::DAI_CHAIR => __('Kontrolný list a Platobný príkaz: vedúci zamestnanec.'),
            self::FINANCIAL_DIRECTOR => __('Kontrolný list a Platobný príkaz: rozpočtár.'),
        };
    }
}
