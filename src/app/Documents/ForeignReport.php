<?php

namespace App\Documents;

use App\Enums\DocumentType;
use App\Enums\TripType;

/** Every claim in euros and in the foreign currency; the allowance (vreckové) is never claimed. */
final class ForeignReport extends TripReport
{
    protected function type(): DocumentType
    {
        return DocumentType::FOREIGN_REPORT;
    }

    protected function tripType(): TripType
    {
        return TripType::FOREIGN;
    }

    protected function wrongTypeRefusal(): string
    {
        return 'DOMESTIC_REPORT not applicable for foreign trips.';
    }

    protected function values(): array
    {
        $trip = $this->trip;
        $prepaidFee = $this->prepaidFeeAmount();

        return [
            'sofiaID' => $trip->sofia_id,

            'name' => $trip->user->first_name.' '.$trip->user->last_name,
            'department' => $trip->user->department,

            'datetimeStart' => $trip->datetime_start->format('d.m.Y H.i'),
            'placeStart' => $trip->place_start,
            'datetimeBorderCrossingStart' => $trip->datetime_border_crossing_start->format('d.m.Y H.i'),

            'country' => $trip->country->name,
            'place' => $trip->place,

            'datetimeEnd' => $trip->datetime_end->format('d.m.Y H.i'),
            'placeEnd' => $trip->place_end,
            'datetimeBorderCrossingEnd' => $trip->datetime_border_crossing_end->format('d.m.Y H.i'),

            'sppSymbol' => $trip->sppSymbol?->spp_symbol ?? '',
            'transportation' => $trip->transport->name,

            'travellingExpenseForeign' => $trip->travellingExpense->amount_foreign ?? self::NOT_CLAIMED,
            'travellingExpense' => $trip->travellingExpense->amount_eur ?? self::NOT_CLAIMED,

            'accommodationExpenseForeign' => $trip->accommodationExpense->amount_foreign ?? self::NOT_CLAIMED,
            'accommodationExpense' => $trip->accommodationExpense->amount_eur ?? self::NOT_CLAIMED,

            'mealsReimbursementForeign' => $this->mealsReimbursementText(),
            'mealsReimbursement' => $this->mealsReimbursementText(),

            'participationExpenseForeign' => $prepaidFee ?? ($trip->participationExpense->amount_foreign ?? self::NOT_CLAIMED),
            'participationExpense' => $prepaidFee ?? ($trip->participationExpense->amount_eur ?? self::NOT_CLAIMED),

            'insuranceExpenseForeign' => $trip->insuranceExpense->amount_foreign ?? self::NOT_CLAIMED,
            'insuranceExpense' => $trip->insuranceExpense->amount_eur ?? self::NOT_CLAIMED,

            'otherExpensesForeign' => $trip->otherExpense->amount_foreign ?? self::NOT_CLAIMED,
            'otherExpenses' => $trip->otherExpense->amount_eur ?? self::NOT_CLAIMED,

            'allowanceForeign' => self::NOT_CLAIMED,
            'allowance' => self::NOT_CLAIMED,

            'advanceExpenseForeign' => $trip->advanceExpense->amount_foreign ?? self::NOT_CLAIMED,
            'advanceExpense' => $trip->advanceExpense->amount_eur ?? self::NOT_CLAIMED,

            'invitationCaseCharges' => $trip->expense_estimation,
            'conclusion' => $trip->conclusion,
            'iban' => $trip->iban,
        ] + $this->mealValues();
    }
}
