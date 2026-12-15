<?php

namespace App\Documents;

use App\Enums\DocumentType;
use App\Enums\TripType;

final class DomesticReport extends TripReport
{
    protected function type(): DocumentType
    {
        return DocumentType::DOMESTIC_REPORT;
    }

    protected function tripType(): TripType
    {
        return TripType::DOMESTIC;
    }

    protected function wrongTypeRefusal(): string
    {
        return 'FOREIGN_REPORT not applicable for domestic trips.';
    }

    protected function values(): array
    {
        $trip = $this->trip;

        return [
            'sofiaID' => $trip->sofia_id,

            'name' => $trip->user->nameWithDegrees(),
            'department' => $trip->user->department,

            'dateStart' => $trip->datetime_start->format('d.m.Y'),
            'placeStart' => $trip->place_start,
            'timeStart' => $trip->datetime_start->format('H.i'),

            'place' => $trip->place,

            'dateEnd' => $trip->datetime_end->format('d.m.Y'),
            'placeEnd' => $trip->place_end,
            'timeEnd' => $trip->datetime_end->format('H.i'),

            'sppSymbol' => $trip->sppSymbol?->spp_symbol ?? '',
            'transportation' => $trip->transport->name,

            'travellingExpense' => $trip->travellingExpense->amount_eur ?? self::NOT_CLAIMED,
            'accommodationExpense' => $trip->accommodationExpense->amount_eur ?? self::NOT_CLAIMED,
            'mealsReimbursement' => $this->mealsReimbursementText(),
            'participationExpense' => $this->prepaidFeeAmount()
                ?? ($trip->participationExpense->amount_eur ?? self::NOT_CLAIMED),
            'otherExpenses' => $trip->otherExpense->amount_eur ?? self::NOT_CLAIMED,

            'conclusion' => $trip->conclusion,
            'iban' => $trip->iban,
            'address' => $trip->user->address,
        ] + $this->mealValues();
    }
}
