<?php

namespace App\Services;

use App\Enums\PritomnostAbsenceConfirmedStatus;
use App\Enums\ReceiptKind;
use App\Enums\TripState;
use App\Enums\TripType;
use App\Events\CancellationRequested;
use App\Events\NoteAdded;
use App\Events\TripCancelled;
use App\Events\TripClosed;
use App\Events\TripConfirmed;
use App\Events\TripCreated;
use App\Events\TripUpdated;
use App\Exceptions\TripNotSaved;
use App\Exceptions\TripStateNotAllowed;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\Contribution;
use App\Models\Expense;
use App\Models\Reimbursement;
use App\Models\TripContribution;
use App\Models\User;
use Closure;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Every change of a trip (Application Service): checks that the state of the trip allows it (TripState::canBecome),
 * saves it in one transaction, writes the absences to Pritomnost at once where they change, and announces it by
 * a domain event, whose listeners send the mails.
 */
class TripWorkflow
{
    /** Columns of a trip that Pritomnost shows: when one changes, the absences move. */
    private const COLUMNS_SHOWN_IN_PRITOMNOST = ['datetime_start', 'datetime_end', 'type'];

    public function __construct(
        private readonly PritomnostGateway $pritomnost,
        private readonly ExpenseReceiptStore $receipts,
    ) {}

    /**
     * Plans a new trip of the traveller, with everything the form sent.
     *
     * @throws TripNotSaved
     */
    public function create(User $traveller, TripSubmission $submission, User $sender): BusinessTrip
    {
        $feeInvoices = [];
        $storedAttachment = null;

        try {
            $trip = DB::transaction(function () use ($traveller, $submission, $sender, &$feeInvoices, &$storedAttachment) {
                if ($submission->ibanForProfile !== null) {
                    User::updateIbanOfUserWithId($traveller->id, $submission->ibanForProfile);
                }

                $trip = BusinessTrip::create(['user_id' => $traveller->id] + $submission->tripData);
                $this->saveCompanions($trip, $submission->companionIds);
                if ($submission->reimbursement !== null) {
                    $this->saveReimbursement($trip, $submission->reimbursement);
                }
                if ($submission->conferenceFee !== null) {
                    $this->saveConferenceFee($trip, $submission->conferenceFee);
                    $feeInvoices = $this->receipts->add($trip, [ReceiptKind::FEE_INVOICE->value => $submission->feeInvoices], $sender);
                }
                if ($submission->contributions !== null) {
                    $this->saveContributions($trip, $submission->contributions);
                }
                if ($submission->attachment !== null) {
                    $storedAttachment = $this->storeAttachment($trip, $submission->attachment);
                }

                $traveller->update($submission->travellerData);
                $trip->country->incrementTripsCount();

                return $trip;
            });
        } catch (Throwable $e) {
            $this->receipts->discardFiles($feeInvoices);
            if ($storedAttachment !== null) {
                Storage::disk(BusinessTrip::ATTACHMENTS_DISK)->delete($storedAttachment);
            }
            Log::error('Creating a business trip failed', ['exception' => $e, 'user_id' => $traveller->id]);

            throw new TripNotSaved($e);
        }

        TripCreated::dispatch($trip);

        return $trip;
    }

    /**
     * The traveller changes the planned trip, until the secretariat confirms it.
     *
     * @throws TripNotSaved
     */
    public function edit(BusinessTrip $trip, TripSubmission $submission): AbsenceSync
    {
        if (! $trip->state->allowsTravellerEdits()) {
            throw TripStateNotAllowed::forUpdate();
        }

        return $this->update($trip, function () use ($trip, $submission) {
            $this->saveTripData($trip, $submission->tripData);
            $this->saveCompanions($trip, $submission->companionIds);
            $this->fitMealDeductionsToDuration($trip);

            if ($trip->without_reimbursement) {
                $this->removeReimbursement($trip);
                $this->removeConferenceFee($trip);
            }

            $trip->user->update($submission->travellerData);
        });
    }

    /**
     * The traveller files the report of the confirmed trip after returning: the trip is completed.
     *
     * @throws TripNotSaved
     */
    public function fileReport(BusinessTrip $trip, TripSubmission $submission): AbsenceSync
    {
        if (! $trip->state->canBecome(TripState::COMPLETED)) {
            throw TripStateNotAllowed::forUpdate();
        }

        return $this->update($trip, function () use ($trip, $submission) {
            if ($trip->without_reimbursement) {
                $this->claimNothing($trip);
            } else {
                $this->saveExpenses($trip, $submission->expenses);
            }
            $this->saveTripData($trip, $submission->tripData + ['state' => TripState::COMPLETED]);
            $this->fitMealDeductionsToDuration($trip);
        });
    }

    /**
     * The secretariat corrects the trip in any state but cancelled; a correction of a closed trip is logged.
     *
     * @throws TripNotSaved
     */
    public function correct(BusinessTrip $trip, TripSubmission $submission, User $secretariat): AbsenceSync
    {
        if (! $trip->state->allowsSecretariatCorrections()) {
            throw TripStateNotAllowed::forUpdate();
        }

        return $this->saveCorrection($trip, $submission, $secretariat, []);
    }

    /**
     * The secretariat corrects the confirmed trip and files the traveller's report with it.
     *
     * @throws TripNotSaved
     */
    public function correctAndFileReport(BusinessTrip $trip, TripSubmission $submission, User $secretariat): AbsenceSync
    {
        if (! $trip->state->allowsSecretariatCorrections()) {
            throw TripStateNotAllowed::forUpdate();
        }
        if (! $trip->state->canBecome(TripState::COMPLETED)) {
            throw TripStateNotAllowed::forReport();
        }

        return $this->saveCorrection($trip, $submission, $secretariat, ['state' => TripState::COMPLETED]);
    }

    /** The secretariat confirms the new trip under the identifier from SOFIA. */
    public function confirm(BusinessTrip $trip, string $identifier): AbsenceSync
    {
        return $this->confirmSaving($trip, $identifier, static fn () => null);
    }

    /**
     * The secretariat confirms the trip of a traveller outside the staff and links them to Pritomnost by the
     * typed number; without a number their absences are not written.
     */
    public function confirmLinkingAttendance(BusinessTrip $trip, string $identifier, ?string $attendanceNumber): AbsenceSync
    {
        return $this->confirmSaving($trip, $identifier,
            static fn () => $trip->user->update(['personal_id_dochadzka' => $attendanceNumber]));
    }

    /** The secretariat cancels the trip; its absences are removed from Pritomnost. */
    public function cancel(BusinessTrip $trip, ?string $reason): AbsenceSync
    {
        if (! $trip->state->canBecome(TripState::CANCELLED)) {
            throw TripStateNotAllowed::forCancellation();
        }

        $this->transactionInSameState($trip, function () use ($trip, $reason) {
            $trip->update(['state' => TripState::CANCELLED, 'cancellation_reason' => $reason]);
            $trip->country->decrementTripsCount();
        });

        $absences = $this->pritomnost->knows($trip->user)
            ? $this->pritomnost->removeTripAbsences($trip)
            : AbsenceSync::notNeeded();

        TripCancelled::dispatch($trip);

        return $absences;
    }

    /** The traveller asks the secretariat to cancel the trip. */
    public function requestCancellation(BusinessTrip $trip, string $reason): void
    {
        if (! $trip->state->canBecome(TripState::CANCELLATION_REQUEST)) {
            throw TripStateNotAllowed::forCancellationRequest();
        }

        $this->transactionInSameState($trip, function () use ($trip, $reason) {
            $trip->update(['state' => TripState::CANCELLATION_REQUEST]);
            $trip->update(['cancellation_reason' => $reason]);
        });

        CancellationRequested::dispatch($trip);
    }

    /** The secretariat closes the completed trip as processed. */
    public function close(BusinessTrip $trip): void
    {
        if (! $trip->state->canBecome(TripState::CLOSED)) {
            throw TripStateNotAllowed::forClosing();
        }

        $this->transactionInSameState($trip, fn () => $trip->update(['state' => TripState::CLOSED]));

        TripClosed::dispatch($trip);
    }

    /** The traveller leaves a note for the secretariat, in any state of the trip; it replaces the previous one. */
    public function addNote(BusinessTrip $trip, string $note): void
    {
        DB::transaction(fn () => $trip->update(['note' => $note]));

        NoteAdded::dispatch($trip);
    }

    /**
     * Adds or replaces the attachment of an existing trip (#205), on its own so that nothing else has to be
     * saved or filed with it. The old file is deleted only after the trip points to the new one.
     */
    public function replaceAttachment(BusinessTrip $trip, UploadedFile $file): void
    {
        $previous = $trip->upload_name;
        $stored = Storage::disk(BusinessTrip::ATTACHMENTS_DISK)->putFile('', $file);

        try {
            DB::transaction(fn () => $trip->update(['upload_name' => $stored, 'upload_original_name' => $file->getClientOriginalName()]));
        } catch (Exception $e) {
            Storage::disk(BusinessTrip::ATTACHMENTS_DISK)->delete($stored);
            throw $e;
        }

        if ($previous) {
            Storage::disk(BusinessTrip::ATTACHMENTS_DISK)->delete($previous);
        }
    }

    /**
     * Saves the change in one transaction, provided the trip is still in the state the action was decided on. The
     * row stays locked until the end, so of two actions at once the second waits and then finds the state changed.
     *
     * @throws TripStateNotAllowed
     */
    private function transactionInSameState(BusinessTrip $trip, Closure $change): void
    {
        DB::transaction(function () use ($trip, $change) {
            $stored = BusinessTrip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            if ($stored->state !== $trip->state) {
                throw TripStateNotAllowed::changedMeanwhile();
            }
            // Other columns may have been changed too: what is saved now has to be compared with what is stored
            $trip->setRawAttributes($stored->getAttributes(), sync: true);
            $trip->setRelations([]);

            $change();
        });
    }

    /** Saves the columns of the trip; one that goes elsewhere now is counted for its new country. */
    private function saveTripData(BusinessTrip $trip, array $data): void
    {
        $countryBefore = $trip->country;
        $trip->fill($data);
        $goesElsewhere = $trip->isDirty('country_id');
        $trip->save();

        if ($goesElsewhere) {
            $countryBefore->decrementTripsCount();
            $trip->unsetRelation('country');
            $trip->country->incrementTripsCount();
        }
    }

    /**
     * Saves the change in one transaction, announces it and moves the absences in Pritomnost when the dates or
     * the type changed.
     *
     * @throws TripNotSaved
     */
    private function update(BusinessTrip $trip, Closure $change): AbsenceSync
    {
        $before = [];

        try {
            $this->transactionInSameState($trip, function () use ($trip, $change, &$before) {
                $before = $trip->getAttributes();
                $change();
            });
        } catch (TripStateNotAllowed $refusal) {
            throw $refusal;
        } catch (Exception $e) {
            Log::error('Updating a business trip failed', ['exception' => $e, 'trip_id' => $trip->id]);

            throw new TripNotSaved($e);
        }

        return $this->afterUpdate($trip, $before);
    }

    private function afterUpdate(BusinessTrip $trip, array $before): AbsenceSync
    {
        TripUpdated::dispatch($trip);

        if (! $this->changesWhatPritomnostShows($before, $trip->getAttributes()) || ! $this->pritomnost->knows($trip->user)) {
            return AbsenceSync::notNeeded();
        }

        return $this->pritomnost->moveTripAbsences($trip);
    }

    /** @throws TripNotSaved */
    private function saveCorrection(BusinessTrip $trip, TripSubmission $submission, User $secretariat, array $stateChange): AbsenceSync
    {
        $correctsClosedTrip = $trip->state === TripState::CLOSED;
        $hasTravellerReturned = $trip->state->hasTravellerReturned();
        $before = [];

        try {
            $this->transactionInSameState($trip, function () use ($trip, $submission, $stateChange, $hasTravellerReturned, &$before) {
                $before = $trip->getAttributes();
                if ($hasTravellerReturned) {
                    if ($submission->expenses === null) {
                        $this->claimNothing($trip);
                    } else {
                        $this->saveExpenses($trip, $submission->expenses);
                    }
                }

                if ($submission->reimbursement !== null) {
                    $this->saveReimbursement($trip, $submission->reimbursement);
                } else {
                    $this->removeReimbursement($trip);
                }

                if ($submission->conferenceFee !== null) {
                    $this->saveConferenceFee($trip, $submission->conferenceFee);
                } else {
                    $this->removeConferenceFee($trip);
                }

                $this->saveContributions($trip, $submission->contributions ?? []);
                $trip->user->update($submission->travellerData);

                $this->saveTripData($trip, $submission->tripData + $stateChange);
                $this->saveCompanions($trip, $submission->companionIds);
                $this->fitMealDeductionsToDuration($trip);
            });
        } catch (TripStateNotAllowed $refusal) {
            throw $refusal;
        } catch (Exception $e) {
            Log::error('Updating a business trip failed', ['exception' => $e, 'trip_id' => $trip->id]);

            throw new TripNotSaved($e);
        }

        // Outside the transaction: the correction is saved, a failing log must not report it as lost
        if ($correctsClosedTrip) {
            $this->logClosedTripCorrection($trip, $secretariat, $before);
        }

        return $this->afterUpdate($trip, $before);
    }

    private function confirmSaving(BusinessTrip $trip, string $identifier, Closure $alsoSave): AbsenceSync
    {
        if (! $trip->state->canBecome(TripState::CONFIRMED)) {
            throw TripStateNotAllowed::forConfirmation();
        }

        $this->transactionInSameState($trip, function () use ($trip, $identifier, $alsoSave) {
            $trip->update(['state' => TripState::CONFIRMED, 'sofia_id' => $identifier]);
            $alsoSave();
        });

        $absences = $this->pritomnost->knows($trip->user)
            ? $this->pritomnost->recordTripAbsences($trip, PritomnostAbsenceConfirmedStatus::UNCONFIRMED)
            : AbsenceSync::notNeeded();

        TripConfirmed::dispatch($trip, $absences->recordedAbsences());

        return $absences;
    }

    private function changesWhatPritomnostShows(array $before, array $after): bool
    {
        foreach (self::COLUMNS_SHOWN_IN_PRITOMNOST as $column) {
            if ($before[$column] !== $after[$column]) {
                return true;
            }
        }

        return false;
    }

    /**
     * Until change auditing (2B.7) a correction of a closed trip leaves at least a trace in the log: who, which
     * trip and which of its columns changed. Values stay out of the log, they may be personal data. Changes in
     * related records (expenses, conference fee, the traveller's data) are not listed; auditing will cover them.
     * The trip is read again because it went through several updates.
     * A warning, because production logs nothing below that level (LOG_LEVEL, task 1.4.6).
     */
    private function logClosedTripCorrection(BusinessTrip $trip, User $secretariat, array $attributesBefore): void
    {
        $changed = array_keys(array_diff_assoc($trip->fresh()->getAttributes(), $attributesBefore));

        Log::warning('Closed trip corrected by the secretariat', [
            'trip' => $trip->id,
            'user' => $secretariat->id,
            'changed' => array_values(array_diff($changed, ['updated_at'])),
        ]);
    }

    /** @return string the name the file is stored under */
    private function storeAttachment(BusinessTrip $trip, UploadedFile $file): string
    {
        $stored = Storage::disk(BusinessTrip::ATTACHMENTS_DISK)->putFile('', $file);
        $trip->update(['upload_name' => $stored, 'upload_original_name' => $file->getClientOriginalName()]);

        return $stored;
    }

    /** @param list<int>|null $companionIds null leaves the companions as they are */
    private function saveCompanions(BusinessTrip $trip, ?array $companionIds): void
    {
        if ($companionIds !== null) {
            $trip->companions()->sync($companionIds);
        }
    }

    private function saveReimbursement(BusinessTrip $trip, array $data): void
    {
        $reimbursement = $trip->reimbursement;
        if ($reimbursement === null) {
            $trip->update(['reimbursement_id' => Reimbursement::create($data)->id]);
        } else {
            $reimbursement->update($data);
        }
    }

    private function removeReimbursement(BusinessTrip $trip): void
    {
        $trip->reimbursement()->delete();
        $trip->update(['reimbursement_id' => null]);
    }

    private function saveConferenceFee(BusinessTrip $trip, array $data): void
    {
        $conferenceFee = $trip->conferenceFee;
        if ($conferenceFee === null) {
            $trip->update(['conference_fee_id' => ConferenceFee::create($data)->id]);
        } else {
            $conferenceFee->update($data);
        }
    }

    private function removeConferenceFee(BusinessTrip $trip): void
    {
        $trip->conferenceFee()->delete();
        $trip->update(['conference_fee_id' => null]);
        // Its invoices would be left where nobody can see or remove them (O49)
        $this->receipts->removeAllOf($trip, ReceiptKind::FEE_INVOICE);
    }

    /** @param array<int, array<string, mixed>> $contributions the ticked ones by id; the others are removed */
    private function saveContributions(BusinessTrip $trip, array $contributions): void
    {
        foreach (Contribution::all()->pluck('id') as $id) {
            if (! array_key_exists($id, $contributions)) {
                $trip->contributions()->detach($id);

                continue;
            }

            $tripContributionData = $contributions[$id] + ['business_trip_id' => $trip->id];
            if ($trip->contributions->where('id', $id)->first() === null) {
                TripContribution::create($tripContributionData);
            } else {
                $trip->contributions()->updateExistingPivot($tripContributionData['contribution_id'], $tripContributionData);
            }
        }
    }

    /**
     * Filing the report of a trip without reimbursement: nothing is paid out, so no expense and no meal
     * allowance is claimed (only the conclusion is reported).
     */
    private function claimNothing(BusinessTrip $trip): void
    {
        $trip->update(['meals_reimbursement' => false, 'not_reimbursed_meals' => null]);
    }

    private function saveExpenses(BusinessTrip $trip, array $expenses): void
    {
        $trip->update([
            'expense_estimation' => $expenses['expense_estimation'],
            'meals_reimbursement' => ! $expenses['no_meals_reimbursed'],
        ]);
        unset($expenses['expense_estimation'], $expenses['no_meals_reimbursed']);

        foreach ($expenses as $name => $expenseData) {
            $data = [
                'amount_eur' => $expenseData[$name.'_expense_eur'],
                'amount_foreign' => $trip->type === TripType::FOREIGN ? $expenseData[$name.'_expense_foreign'] : null,
                'reimburse' => $expenseData[$name.'_expense_not_reimburse'] === null,
            ];
            $expense = $trip->{$name.'Expense'};
            if ($expense === null) {
                $trip->update([$name.'_expense_id' => Expense::create($data)->id]);
            } else {
                $expense->update($data);
            }
        }
    }

    /** After the dates of a trip change, its meal deductions have to cover exactly the new days (#204). */
    private function fitMealDeductionsToDuration(BusinessTrip $trip): void
    {
        if ($trip->not_reimbursed_meals !== null) {
            $trip->update(['not_reimbursed_meals' => $trip->mealDeductions()->toFlags()]);
        }
    }
}
