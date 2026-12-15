<?php

namespace App\Enums;

use App\Documents\CompensationAgreement;
use App\Documents\ControlSheet;
use App\Documents\DomesticReport;
use App\Documents\ForeignReport;
use App\Documents\ForeignTripAffidavit;
use App\Documents\PaymentOrder;
use App\Documents\TripDocument;
use App\Documents\TripForm;
use App\Models\BusinessTrip;
use App\Support\DocumentSettings;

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

    /** The document of this kind for the trip (Factory Method): the one place a kind becomes a class. */
    public function documentFor(BusinessTrip $trip, DocumentSettings $settings): TripDocument
    {
        return match ($this) {
            self::FOREIGN_TRIP_AFFIDAVIT => new ForeignTripAffidavit($trip, $settings),
            self::COMPENSATION_AGREEMENT => new CompensationAgreement($trip, $settings),
            self::CONTROL_SHEET => new ControlSheet($trip, $settings),
            self::PAYMENT_ORDER => new PaymentOrder($trip, $settings),
            self::DOMESTIC_REPORT => new DomesticReport($trip, $settings),
            self::FOREIGN_REPORT => new ForeignReport($trip, $settings),
            self::TRIP_FORM => new TripForm($trip, $settings),
        };
    }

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
