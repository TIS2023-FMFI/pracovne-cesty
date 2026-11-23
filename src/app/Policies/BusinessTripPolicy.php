<?php

namespace App\Policies;

use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class BusinessTripPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, BusinessTrip $businessTrip): bool
    {
        return $user->hasRole('admin')
            || ($user->hasRole('traveller') && $businessTrip->user->is($user));
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('admin|traveller');
    }

    /**
     * Determine whether the user can create a trip that the given traveller will take.
     * Everybody plans their own trips; only the secretariat may do it on behalf of somebody else.
     */
    public function createFor(User $user, User $traveller): bool
    {
        return $traveller->is($user) || $user->hasRole('admin');
    }

    /**
     * The traveller may change the attachment until the report is filed, the secretariat until the trip is closed.
     */
    public function replaceAttachment(User $user, BusinessTrip $businessTrip): bool
    {
        if ($businessTrip->state->isFinal()) {
            return false;
        }

        return $user->hasRole('admin')
            || ($this->view($user, $businessTrip) && in_array($businessTrip->state, [TripState::NEW, TripState::CONFIRMED], true));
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

        return $user->hasRole('admin')
            || ($this->view($user, $businessTrip) && $businessTrip->state === TripState::CONFIRMED);
    }

    /**
     * The invoice for a conference fee paid in advance (O49): from the moment the fee is requested until the trip
     * is closed, by the traveller or the secretariat.
     */
    public function manageFeeInvoice(User $user, BusinessTrip $businessTrip): bool
    {
        return $businessTrip->conference_fee_id !== null
            && ! $businessTrip->state->isFinal()
            && ($user->hasRole('admin') || $this->view($user, $businessTrip));
    }

    /**
     * Determine whether the user can update the model.
    public function update(User $user, BusinessTrip $businessTrip): bool
    {
        return $this->view($user, $businessTrip);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, BusinessTrip $businessTrip): bool
    {
        //
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, BusinessTrip $businessTrip): bool
    {
        //
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, BusinessTrip $businessTrip): bool
    {
        //
    }
}
