<?php

namespace App\Http\Requests\Trips;

use App\Models\BusinessTrip;
use App\Models\ExpenseReceipt;
use App\Models\User;
use App\Rules\AllowedAttachment;
use App\Rules\KeepableFileName;
use App\Services\TripSubmission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * The form of a new trip, sent by the traveller or by the secretariat on behalf of a traveller.
 */
class StoreTripRequest extends TripFormRequest
{
    private const TRAVELLER = 'target_user';

    /** Fields the new-trip form enters as a separate date and time (#208). */
    private const DATE_TIME_FIELDS = ['datetime_start', 'datetime_end'];

    /** How far back and ahead a NEW trip may start; a start outside is taken for a mistyped year. */
    private const NEW_TRIP_START_YEARS_BACK = 1;

    private const NEW_TRIP_START_YEARS_AHEAD = 2;

    private const MISTYPED_START_YEAR = 'Skontrolujte rok začiatku cesty.';

    private const DUPLICATE = 'duplicate';

    private const DUPLICATE_MESSAGE = 'Cesta s rovnakými údajmi už v systéme existuje a preto táto cesta nebola uložená.';

    private const ATTACHMENT = 'upload_name';

    private const FEE_INVOICES = 'fee_invoices';

    /** Everybody plans their own trips; only the secretariat may do it on behalf of somebody else (trip policy). */
    public function authorize(): bool
    {
        $traveller = $this->traveller();
        if ($traveller !== null) {
            Gate::authorize('createFor', [BusinessTrip::class, $traveller]);
        }

        return true;
    }

    /** The traveller named by the form, the sender when it names nobody; null when no such account exists. */
    public function traveller(): ?User
    {
        return once(function () {
            $travellerId = $this->input(self::TRAVELLER);
            if (! $travellerId) {
                return $this->user();
            }

            return is_scalar($travellerId) ? User::find($travellerId) : null;
        });
    }

    public function rules(): array
    {
        $traveller = $this->traveller();

        $rules = [self::TRAVELLER => 'nullable|integer']
            + $this->travellerRules()
            + $this->newTripStartRules()
            + $this->itineraryRules()
            + $this->tripDetailRules()
            + $this->institutionRules(null)
            + $this->purposeProofRules()
            + $this->companionRules($traveller)
            + $this->reimbursementRules()
            + $this->conferenceFeeRules()
            + $this->feeInvoiceRules();

        if ($traveller?->user_type->statesContribution()) {
            $rules += $this->contributionRules();
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'datetime_start.after_or_equal' => __(self::MISTYPED_START_YEAR),
            'datetime_start.before_or_equal' => __(self::MISTYPED_START_YEAR),
            'event_url.required_without' => __(self::LINK_OR_DOCUMENT_MESSAGE),
            'fee_invoices.max' => __('Faktúr k vložnému môže byť najviac :max.', ['max' => ExpenseReceipt::MAX_PER_KIND]),
        ];
    }

    /** A trip the traveller already has (same place and days) is told together with the other mistakes. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['place', 'datetime_start', 'datetime_end']) || $this->traveller() === null) {
                return;
            }

            $dateStart = date('Y-m-d', strtotime($this->input('datetime_start')));
            $dateEnd = date('Y-m-d', strtotime($this->input('datetime_end')));
            if (BusinessTrip::isDuplicate($this->traveller()->id, $this->input('place'), $dateStart, $dateEnd)) {
                $validator->errors()->add(self::DUPLICATE, __(self::DUPLICATE_MESSAGE));
            }
        }];
    }

    /** The account number of the first trip completes the profile too. */
    public function travellerData(): array
    {
        return parent::travellerData() + $this->safe()->only(['iban']);
    }

    /** Everything the form sent, to be saved by TripWorkflow::create. */
    public function submission(): TripSubmission
    {
        return new TripSubmission(
            tripData: $this->tripData(),
            travellerData: $this->travellerData(),
            companionIds: $this->companionIds(),
            reimbursement: $this->reimbursement(),
            conferenceFee: $this->conferenceFee(),
            contributions: $this->contributionsOfExternalTraveller(),
            feeInvoices: $this->feeInvoices(),
            attachment: $this->attachment(),
        );
    }

    /** The data of the trip itself, without its attachment, reimbursement, conference fee and contributions. */
    private function tripData(): array
    {
        $trip = $this->validatedPart($this->itineraryRules())
            + $this->tripDetailsFrom($this->validatedPart($this->tripDetailRules()))
            + $this->validatedPart($this->institutionRules(null));

        return array_merge($trip, $this->safe()->only(['event_url']));
    }

    /** Contributions are filled in only for a traveller from outside the faculty; null leaves them out. */
    private function contributionsOfExternalTraveller(): ?array
    {
        return $this->traveller()->user_type->statesContribution() ? $this->contributions() : null;
    }

    private function attachment(): ?UploadedFile
    {
        return $this->hasFile(self::ATTACHMENT) ? $this->file(self::ATTACHMENT) : null;
    }

    /**
     * The optional invoices for a conference fee paid in advance (O49); later they are added on the trip page like receipts.
     *
     * @return list<UploadedFile>
     */
    private function feeInvoices(): array
    {
        return $this->requestsConferenceFee() ? array_values(array_filter((array) $this->file(self::FEE_INVOICES))) : [];
    }

    protected function prepareForValidation(): void
    {
        $this->combineDateAndTimeFields();
        $this->keepConferenceFeeInOneForm();
    }

    /**
     * A new trip starts at most a year back and two years ahead: a start outside is a mistyped year
     * (production 16. 11. 2026: 0206 instead of 2026). Existing trips are not held to this, so old ones stay editable.
     */
    private function newTripStartRules(): array
    {
        return [
            'datetime_start' => [
                'required',
                'date',
                'after_or_equal:'.now()->subYears(self::NEW_TRIP_START_YEARS_BACK)->toDateTimeString(),
                'before_or_equal:'.now()->addYears(self::NEW_TRIP_START_YEARS_AHEAD)->toDateTimeString(),
            ],
        ];
    }

    /** O20: what the trip is for must be documented by a link to the event or a document. */
    private function purposeProofRules(): array
    {
        return [
            'event_url' => 'nullable|required_without:'.self::ATTACHMENT.'|url|max:200',
            self::ATTACHMENT => [...AllowedAttachment::rulesForOptionalFile(), new KeepableFileName],
        ];
    }

    /** Invoices come only with a requested fee; the hidden fee section still sends its file input. */
    private function feeInvoiceRules(): array
    {
        if (! $this->requestsConferenceFee()) {
            return [];
        }

        return [
            self::FEE_INVOICES => ['nullable', 'array', 'max:'.ExpenseReceipt::MAX_PER_KIND],
            self::FEE_INVOICES.'.*' => [...AllowedAttachment::rulesForOptionalFile(), new KeepableFileName],
        ];
    }

    /**
     * The new-trip form sends date and time separately and joins them in the browser (#208); when the browser
     * did not (no JavaScript), join them here so the rest of the request looks the same.
     */
    private function combineDateAndTimeFields(): void
    {
        foreach (self::DATE_TIME_FIELDS as $field) {
            $date = $this->input($field.'_date');
            $time = $this->input($field.'_time');
            if (! $this->filled($field) && is_string($date) && is_string($time) && $date !== '' && $time !== '') {
                $this->merge([$field => $date.'T'.$time]);
            }
        }
    }
}
