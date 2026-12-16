<?php

namespace App\Http\Requests\Trips;

use App\Documents\PersonalNumber;
use App\Enums\Permission;
use App\Enums\TripState;
use App\Exceptions\TripStateNotAllowed;
use App\Models\BusinessTrip;
use App\Models\User;
use App\Rules\UnusedTripIdentifier;
use App\Services\TripSubmission;
use App\Support\DocumentSettings;

/**
 * The edit form of a trip. What it sends depends on who sends it and on the state of the trip: the traveller
 * changes a new trip or files the report of a confirmed one; the secretariat corrects any trip but a cancelled one.
 * Any other change is refused before the form is checked, as TripWorkflow would refuse it.
 */
class UpdateTripRequest extends TripFormRequest
{
    /** Second submit button of the secretariat's edit form: save and file the traveller's report. */
    private const FILE_REPORT = 'file_report';

    private const IDENTIFIER = 'sofia_id';

    private const PERSONAL_NUMBER = 'personal_number';

    public function trip(): BusinessTrip
    {
        return $this->route('trip');
    }

    public function traveller(): User
    {
        return $this->trip()->user;
    }

    public function sentBySecretariat(): bool
    {
        return $this->user()->can(Permission::PROCESS_TRIPS);
    }

    /** The secretariat filed the traveller's report with this save. */
    public function filesReport(): bool
    {
        return $this->boolean(self::FILE_REPORT);
    }

    public function rules(): array
    {
        $state = $this->trip()->state;

        return match (true) {
            $this->sentBySecretariat() && $state->allowsSecretariatCorrections() => $this->correctionRules(),
            $this->sentBySecretariat() => throw TripStateNotAllowed::forUpdate(),
            $state->allowsTravellerEdits() => $this->travellerEditRules(),
            $state->canBecome(TripState::COMPLETED) => $this->reportRules(),
            default => throw TripStateNotAllowed::forUpdate(),
        };
    }

    public function messages(): array
    {
        return ['event_url.required' => __(self::LINK_OR_DOCUMENT_MESSAGE)];
    }

    /** The traveller's changes of the planned trip, for TripWorkflow::edit. */
    public function travellerEdit(): TripSubmission
    {
        return new TripSubmission(
            tripData: $this->editedTripData(),
            travellerData: $this->travellerData(),
            companionIds: $this->companionIds(),
        );
    }

    /** The traveller's report, for TripWorkflow::fileReport. */
    public function travellerReport(): TripSubmission
    {
        return new TripSubmission(tripData: $this->reportedTripData(), expenses: $this->claimedExpenses());
    }

    /** The secretariat's correction, for TripWorkflow::correct and correctAndFileReport. */
    public function correction(): TripSubmission
    {
        return new TripSubmission(
            tripData: $this->correctedTripData(),
            travellerData: $this->travellerData(),
            companionIds: $this->companionIds(),
            reimbursement: $this->reimbursement(),
            conferenceFee: $this->conferenceFee(),
            // Null leaves alone what the page does not show for the type of the traveller
            contributions: $this->trip()->user->user_type->statesContribution() ? $this->contributions() : null,
            expenses: $this->claimedExpenses(),
        );
    }

    /** The trip data the traveller changes in a new trip. */
    private function editedTripData(): array
    {
        return $this->validatedPart($this->itineraryRules())
            + $this->tripDetailsFrom($this->validatedPart($this->tripDetailRules()))
            + $this->validatedPart($this->institutionRules($this->trip()))
            + $this->validatedPart($this->eventLinkRules());
    }

    /** The trip data of the traveller's report: the itinerary as it went, the meals they got and the conclusion. */
    private function reportedTripData(): array
    {
        $data = $this->validatedPart($this->itineraryRules());
        if (! $this->trip()->without_reimbursement) {
            $data['not_reimbursed_meals'] = $this->mealDeductionsOf($this->trip());
        }

        return array_merge($data, $this->validatedPart($this->requiredConclusionRules()));
    }

    /** The trip data the secretariat corrects, with the identifier only when it changes. */
    private function correctedTripData(): array
    {
        $trip = $this->trip();
        $data = $this->validatedPart($this->itineraryRules())
            + $this->tripDetailsFrom($this->validatedPart($this->tripDetailRules()))
            + $this->validatedPart($this->institutionRules($trip))
            + $this->personalNumberData();

        if ($this->claimsExpenses()) {
            $data['not_reimbursed_meals'] = $this->mealDeductionsOf($trip);
        }

        $identifier = $this->validated(self::IDENTIFIER) ?? $trip->sofia_id;
        if ($identifier !== $trip->sofia_id) {
            $data[self::IDENTIFIER] = $identifier;
        }

        return $data;
    }

    /** The expenses of the report, or null when none are claimed. */
    private function claimedExpenses(): ?array
    {
        return $this->claimsExpenses() ? $this->expensesOf($this->trip()) : null;
    }

    /**
     * The traveller claims expenses when the trip is reimbursed; the secretariat sees to them once the traveller
     * has returned, unless the trip is now "bez náhrady" (it may switch that in the same save).
     */
    private function claimsExpenses(): bool
    {
        return $this->sentBySecretariat()
            ? $this->trip()->state->hasTravellerReturned() && ! $this->withoutReimbursement()
            : ! $this->trip()->without_reimbursement;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->sentBySecretariat()) {
            if ($this->trip()->state === TripState::CONFIRMED && $this->claimsExpenses()) {
                $this->keepExpensesInOneForm($this->trip());
            }

            return;
        }

        $this->keepConferenceFeeInOneForm();
        if ($this->claimsExpenses()) {
            $this->keepExpensesInOneForm($this->trip());
        }
    }

    private function travellerEditRules(): array
    {
        $trip = $this->trip();

        return $this->travellerRules()
            + $this->itineraryRules()
            + $this->tripDetailRules()
            + $this->institutionRules($trip)
            + $this->eventLinkRules()
            + $this->companionRules($trip->user);
    }

    private function reportRules(): array
    {
        $rules = $this->requiredConclusionRules() + $this->itineraryRules();
        if ($this->claimsExpenses()) {
            $rules += $this->expenseRules($this->trip());
        }

        return $rules;
    }

    private function correctionRules(): array
    {
        $trip = $this->trip();
        $rules = $this->travellerRules()
            + $this->itineraryRules()
            + $this->tripDetailRules()
            + $this->institutionRules($trip)
            + $this->personalNumberRules()
            + $this->companionRules($trip->user)
            + $this->contributionRules()
            + $this->reimbursementRules()
            + $this->conferenceFeeRules()
            + $this->identifierRules();

        if ($trip->state->hasTravellerReturned()) {
            if ($this->claimsExpenses()) {
                $rules = $this->expenseRules($trip) + $rules;
            }
            // Before the report is filed the secretariat may correct the trip without one (#215)
            if ($this->filesReport() || $trip->state !== TripState::CONFIRMED) {
                $rules = $this->requiredConclusionRules() + $rules;
            }
        }

        return $rules;
    }

    /**
     * O20: a trip documents its purpose by a link or a document. A link that is the only such proof cannot be
     * emptied; older trips with neither stay editable.
     */
    private function eventLinkRules(): array
    {
        $trip = $this->trip();
        $isOnlyProof = $trip->event_url !== null && $trip->event_url !== '' && $trip->upload_name === null;

        return ['event_url' => [$isOnlyProof ? 'required' : 'nullable', 'url', 'max:200']];
    }

    /** Only the secretariat assigns the identifier; a changed one must not belong to another trip. */
    private function identifierRules(): array
    {
        $rules = ['string', 'max:40'];
        if ($this->input(self::IDENTIFIER) !== $this->trip()->sofia_id) {
            $rules[] = new UnusedTripIdentifier($this->trip());
        }

        return [self::IDENTIFIER => $rules];
    }

    /** Only the secretariat may type a personal number for the trip; a form without the field changes nothing. */
    private function personalNumberRules(): array
    {
        return [self::PERSONAL_NUMBER => 'sometimes|nullable|string|max:'.PersonalNumber::MAX_LENGTH];
    }

    private function personalNumberData(): array
    {
        return array_map(
            fn (?string $typed) => PersonalNumber::overrideFrom($typed, $this->trip()->user, DocumentSettings::current()),
            $this->validatedPart($this->personalNumberRules())
        );
    }
}
