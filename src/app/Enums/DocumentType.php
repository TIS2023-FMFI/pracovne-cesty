<?php

namespace App\Enums;

enum DocumentType: int
{
    case FOREIGN_TRIP_AFFIDAVIT = 0;
    case COMPENSATION_AGREEMENT = 1;
    case CONTROL_SHEET = 2;
    case PAYMENT_ORDER = 3;
    case DOMESTIC_REPORT = 4;
    case FOREIGN_REPORT = 5;
    /** All data of a trip (1.6.4); printed from the current data, never kept. */
    case TRIP_FORM = 6;

    public function fileName(): string
    {
        return match ($this) {
            self::FOREIGN_TRIP_AFFIDAVIT => 'cestne_vyhlasenie_k_zahranicnej_pc',
            self::COMPENSATION_AGREEMENT => 'dohoda_o_poskytnuti_cestovnych_nahrad',
            self::CONTROL_SHEET => 'kontrolny_list',
            self::PAYMENT_ORDER => 'platobny_prikaz',
            self::DOMESTIC_REPORT => 'sprava_z_tuzemskej_pc',
            self::FOREIGN_REPORT => 'sprava_zo_zahranicnej_pc',
            self::TRIP_FORM => 'formular_cesty',
        };
    }

    /** The control sheet and the payment order are the secretariat's Word and Excel templates (1.6.6, 1.6.3). */
    public function icon(): string
    {
        return match ($this) {
            self::CONTROL_SHEET => 'fa-file-word',
            self::PAYMENT_ORDER => 'fa-file-excel',
            default => 'fa-file-pdf',
        };
    }

    public function inSlovak(): string
    {
        return match ($this) {
            self::FOREIGN_TRIP_AFFIDAVIT => 'Čestné vyhlásenie k zahraničnej pracovnej ceste',
            self::COMPENSATION_AGREEMENT => 'Dohoda o poskytnutí cestovných náhrad',
            self::CONTROL_SHEET => 'Kontrolný list',
            self::PAYMENT_ORDER => 'Platobný príkaz',
            self::DOMESTIC_REPORT => 'Správa z tuzemskej pracovnej cesty',
            self::FOREIGN_REPORT => 'Správa zo zahraničnej pracovnej cesty',
            self::TRIP_FORM => 'Formulár cesty',
        };
    }
}
