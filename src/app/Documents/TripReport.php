<?php

namespace App\Documents;

use App\Enums\TripState;
use App\Enums\TripType;
use App\ValueObjects\MealDeductions;

/**
 * What the domestic and the foreign report have in common: printed only once the traveller filed the report,
 * each for its own kind of trip, and the same way of printing the claims.
 */
abstract class TripReport extends LatexDocument
{
    protected const NOT_CLAIMED = 'Nenárokujem si';

    /** Tells the secretariat that the conference fee was paid in advance. */
    private const PREPAID_MARK = ' (PR)';

    abstract protected function tripType(): TripType;

    /**
     * Kept word for word from the code before the refactoring, where the names of the two reports are swapped:
     * the domestic report of a foreign trip says FOREIGN_REPORT. An answer nobody reads, so left as it was.
     */
    abstract protected function wrongTypeRefusal(): string;

    public function refusal(): ?string
    {
        if (! in_array($this->trip->state, [TripState::COMPLETED, TripState::CLOSED], true)) {
            return 'Report not available for current trip state.';
        }

        return $this->trip->type !== $this->tripType() ? $this->wrongTypeRefusal() : null;
    }

    protected function mealsReimbursementText(): string
    {
        return $this->trip->meals_reimbursement ? 'Mám záujem' : self::NOT_CLAIMED;
    }

    /**
     * The conference fee paid in advance, followed by the mark telling the secretariat it was prepaid;
     * null when the trip has no such fee.
     */
    protected function prepaidFeeAmount(): ?string
    {
        $amount = $this->trip->conferenceFee->amount ?? null;

        return $amount === null ? null : $amount.self::PREPAID_MARK;
    }

    /** @return array<string, mixed> the meal table at the end of both reports */
    protected function mealValues(): array
    {
        $trip = $this->trip;

        return [
            'withoutReimbursement' => $trip->without_reimbursement,
            'mealsReimbursementBool' => $trip->meals_reimbursement && ! $trip->without_reimbursement,
            'mealsStart' => $trip->datetime_start,
            'days' => $trip->durationInDays(),
            'mealDeductions' => $this->mealDeductionsToPrint(),
        ];
    }

    /** The meal deductions, or null before the traveller has said anything about meals. */
    private function mealDeductionsToPrint(): ?MealDeductions
    {
        return in_array($this->trip->not_reimbursed_meals, [null, ''], true) ? null : $this->trip->mealDeductions();
    }
}
