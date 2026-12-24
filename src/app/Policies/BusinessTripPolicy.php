<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\User;

/**
 * Who may do what with one trip: its traveller by owning it, anybody else by a permission.
 */
class BusinessTripPolicy
{
    public function view(User $user, BusinessTrip $businessTrip): bool
    {
        return $this->isTraveller($user, $businessTrip) || $user->can(Permission::VIEW_ALL_TRIPS);
    }

    public function update(User $user, BusinessTrip $businessTrip): bool
    {
        return $this->isTraveller($user, $businessTrip) || $user->can(Permission::PROCESS_TRIPS);
    }

    /** Everybody plans their own trips; only who processes trips may plan one for somebody else. */
    public function createFor(User $user, User $traveller): bool
    {
        return $traveller->is($user) || $user->can(Permission::PROCESS_TRIPS);
    }

    /** Only the traveller asks; who processes trips cancels the trip directly. */
    public function requestCancellation(User $user, BusinessTrip $businessTrip): bool
    {
        return $this->isTraveller($user, $businessTrip);
    }

    /**
     * The traveller may change the attachment until the report is filed, the secretariat until the trip is closed.
     */
    public function replaceAttachment(User $user, BusinessTrip $businessTrip): bool
    {
        if ($businessTrip->state->isFinal()) {
            return false;
        }

        return $user->can(Permission::PROCESS_TRIPS)
            || ($this->isTraveller($user, $businessTrip) && in_array($businessTrip->state, [TripState::NEW, TripState::CONFIRMED], true));
    }

    /**
     * Adding and removing expense receipts: the traveller while filling in the report, the secretariat until the
     * trip is closed (the same reach as the attachment, but receipts start once the traveller has returned).
     */
    public function manageReceipts(User $user, BusinessTrip $businessTrip): bool
    {
        if ($businessTrip->state->isFinal() || ! $businessTrip->state->hasTravellerReturned()) {
            return false;
        }

        return $user->can(Permission::PROCESS_TRIPS)
            || ($this->isTraveller($user, $businessTrip) && $businessTrip->state === TripState::CONFIRMED);
    }

    /**
     * The invoice for a conference fee paid in advance (O49): from the moment the fee is requested until the trip
     * is closed, by the traveller or the secretariat.
     */
    public function manageFeeInvoice(User $user, BusinessTrip $businessTrip): bool
    {
        return $businessTrip->conference_fee_id !== null
            && ! $businessTrip->state->isFinal()
            && $this->update($user, $businessTrip);
    }

    private function isTraveller(User $user, BusinessTrip $businessTrip): bool
    {
        return $businessTrip->user->is($user);
    }
}
