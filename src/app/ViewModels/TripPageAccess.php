<?php

namespace App\ViewModels;

use App\Enums\Permission;
use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\User;

/**
 * Which parts of the trip page the viewer sees and may fill in (View Model), so the template asks one question
 * per section instead of combining the role and the state of the trip itself.
 */
final class TripPageAccess
{
    private function __construct(
        /** The viewer does the work of the secretariat, also on their own trip. */
        public readonly bool $processesTrips,
        /** The viewer only looks at somebody else's trip (the management). */
        public readonly bool $readOnly,
        public readonly bool $canChangeIdentifier,
        /** The traveller's data, the destination, the financing: everything settled before the trip. */
        public readonly bool $canChangePlan,
        /** The start and the end, which the traveller corrects in the report too. */
        public readonly bool $canChangeItinerary,
        public readonly bool $canFillInReport,
        public readonly bool $canRequestCancellation,
    ) {}

    public static function of(BusinessTrip $trip, User $viewer): self
    {
        $state = $trip->state;
        $processes = $viewer->can(Permission::PROCESS_TRIPS);
        $updates = $viewer->can('update', $trip);
        $changes = static fn (TripState ...$whileTraveller): bool => $updates
            && $state !== TripState::CANCELLED
            && ($processes || in_array($state, $whileTraveller, true));

        return new self(
            processesTrips: $processes,
            readOnly: ! $updates,
            canChangeIdentifier: $changes(),
            canChangePlan: $changes(TripState::NEW),
            canChangeItinerary: $changes(TripState::NEW, TripState::CONFIRMED),
            canFillInReport: $changes(TripState::CONFIRMED),
            canRequestCancellation: ! $processes && $updates && $state->canBecome(TripState::CANCELLATION_REQUEST),
        );
    }
}
