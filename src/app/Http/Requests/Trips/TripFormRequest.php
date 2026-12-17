<?php

namespace App\Http\Requests\Trips;

use App\Enums\Meal;
use App\Enums\TripType;
use App\Models\BusinessTrip;
use App\Models\Contribution;
use App\Models\Country;
use App\Models\User;
use App\Rules\EuroAmountRule;
use App\Rules\LastsAtMostAYear;
use App\Rules\ValidIban;
use App\ValueObjects\EuroAmount;
use App\ValueObjects\MealDeductions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The parts the trip forms share (Form Request pattern): their rules, checked all at once, and the validated data
 * in the shape the trip is saved in. Each form composes the parts it sends in rules().
 */
abstract class TripFormRequest extends FormRequest
{
    /** Sent by the form when it offers the list of companions (see companionRules). */
    public const COMPANIONS_LISTED = 'companions_listed';

    public const LINK_OR_DOCUMENT_MESSAGE = 'Vyplňte odkaz na udalosť alebo nahrajte dokument (napr. pozvánku).';

    /** The trip is "bez náhrady": no SPP symbol, nothing to reimburse. */
    protected const WITHOUT_REIMBURSEMENT = 'without_reimbursement';

    /** Checkboxes that ask for a reimbursement from another SPP symbol and for paying a conference fee. */
    private const REIMBURSEMENT_REQUESTED = 'reimbursement';

    private const CONFERENCE_FEE_REQUESTED = 'conference_fee';

    private const CONCLUSION = 'conclusion';

    private const CONTRIBUTION_PREFIX = 'contribution_';

    private const HOME_COUNTRY = 'Slovensko';

    /** Checkbox names of the meals in the report form, per Meal case; the day index follows (b0, l0, d0, b1, ...). */
    private const MEAL_CHECKBOX_PREFIXES = ['b', 'l', 'd'];

    /** Expenses of every trip; a trip without a paid conference fee adds 'participation', a foreign one 'advance'. */
    private const USUAL_EXPENSES = ['travelling', 'accommodation', 'insurance', 'other'];

    public function authorize(): bool
    {
        // Who may send the form is decided by the route (login and the trip policy)
        return true;
    }

    /** Who travels, which need not be the sender; null when the form names nobody who exists. */
    abstract public function traveller(): ?User;

    /** The traveller's own data, which the form saves to their profile. */
    public function travellerData(): array
    {
        return $this->validatedPart($this->travellerRules());
    }

    /**
     * Colleagues travelling along, or null when the form did not offer the list (a section the user may not
     * change is disabled and sends nothing, so an empty choice cannot be told from an absent one otherwise).
     */
    public function companionIds(): ?array
    {
        if (! $this->has(self::COMPANIONS_LISTED)) {
            return null;
        }

        return $this->validated('companions') ?? [];
    }

    /** The reimbursement from another SPP symbol, or null when none is requested. */
    public function reimbursement(): ?array
    {
        if (! $this->requestsReimbursement()) {
            return null;
        }

        $data = $this->validatedPart($this->reimbursementRules());

        return self::renameKey($data, 'reimbursement_spp_symbol_id', 'spp_symbol_id');
    }

    /** The conference fee to be paid in advance, or null when none is requested. */
    public function conferenceFee(): ?array
    {
        if (! $this->requestsConferenceFee()) {
            return null;
        }

        $data = $this->validatedPart($this->conferenceFeeRules());

        return self::renameKey($data, 'organiser_iban', 'iban');
    }

    /**
     * The ticked contributions of the trip (for travellers from outside the faculty), by contribution id.
     *
     * @return array<int, array{contribution_id: int, detail?: ?string}>
     */
    public function contributions(): array
    {
        $contributions = [];
        foreach ($this->tickedContributionIds() as $id) {
            $data = self::renameKey($this->validatedPart([self::contributionDetailField($id) => null]), self::contributionDetailField($id), 'detail');
            $data['contribution_id'] = $id;
            $contributions[$id] = $data;
        }

        return $contributions;
    }

    public function withoutReimbursement(): bool
    {
        return $this->boolean(self::WITHOUT_REIMBURSEMENT);
    }

    /** The traveller's data: names, degrees, department, and the address, which a traveller from outside must give. */
    protected function travellerRules(): array
    {
        $address = $this->traveller()?->user_type->givesAddress() ? 'required' : 'nullable';

        return [
            'first_name' => 'required|string|max:50',
            'last_name' => 'required|string|max:50',
            'academic_degrees' => 'nullable|string|max:30',
            'academic_degrees_after' => 'nullable|string|max:30',
            'department' => 'required|string|max:10',
            'address' => $address.'|string|max:200',
        ];
    }

    /** Where and when the trip goes, which the traveller may still correct in the report. */
    protected function itineraryRules(): array
    {
        return [
            'transport_id' => 'required|exists:transports,id',
            'place_start' => 'required|string|max:200',
            'place_end' => 'required|string|max:200',
            'datetime_start' => 'required|date',
            'datetime_end' => ['required', 'date', 'after:datetime_start', new LastsAtMostAYear('datetime_start')],
            // #203: leave, cross the border, cross back, return - in this order
            'datetime_border_crossing_start' => 'sometimes|required|date|after_or_equal:datetime_start|before_or_equal:datetime_end',
            'datetime_border_crossing_end' => 'sometimes|required|date|after_or_equal:datetime_border_crossing_start|before_or_equal:datetime_end',
            self::CONCLUSION => 'sometimes|nullable|string|max:5000',
        ];
    }

    /** The conclusion of the report, which filing the report requires. */
    protected function requiredConclusionRules(): array
    {
        return [self::CONCLUSION => 'required|string|max:5000'];
    }

    /** The destination, purpose and funding of the trip, which only the planned trip may change. */
    protected function tripDetailRules(): array
    {
        return [
            'iban' => ['exclude_if:'.self::WITHOUT_REIMBURSEMENT.',true', 'required', 'string', ValidIban::required()],
            'country_id' => 'required|exists:countries,id',
            'transport_id' => 'required|exists:transports,id',
            'place' => 'required|string|max:200',
            'trip_purpose_id' => 'required|integer|min:0',
            'purpose_details' => 'nullable|string|max:200',
            // exclude_if above and below compares with this field; the boolean rule keeps both reading the same yes/no
            self::WITHOUT_REIMBURSEMENT => 'boolean',
            'spp_symbol_id' => 'exclude_if:'.self::WITHOUT_REIMBURSEMENT.',true|required|exists:spp_symbols,id',
        ];
    }

    /**
     * The institution the trip goes to: required for a new trip and once filled in; older trips without it stay editable.
     */
    protected function institutionRules(?BusinessTrip $trip): array
    {
        $isRequired = $trip === null || $trip->institution !== null;

        return ['institution' => [$isRequired ? 'required' : 'nullable', 'string', 'max:200']];
    }

    /** Colleagues travelling along, checked only when the form offers the list. */
    protected function companionRules(?User $traveller): array
    {
        if (! $this->has(self::COMPANIONS_LISTED)) {
            return [];
        }

        return [
            'companions' => 'nullable|array',
            'companions.*' => ['integer', 'distinct', Rule::notIn([$traveller?->id]), Rule::exists(User::class, 'id')],
        ];
    }

    protected function reimbursementRules(): array
    {
        if (! $this->requestsReimbursement()) {
            return [];
        }

        return [
            'reimbursement_spp_symbol_id' => 'required|exists:spp_symbols,id',
            'reimbursement_date' => 'required|date',
        ];
    }

    protected function conferenceFeeRules(): array
    {
        if (! $this->requestsConferenceFee()) {
            return [];
        }

        return [
            'organiser_name' => 'required|string|max:100',
            'ico' => 'nullable|string|max:8',
            'organiser_address' => 'required|string|max:200',
            'organiser_iban' => ['required', 'string', ValidIban::orIbanlessAccount()],
            // A fee abroad may be due in another currency ('USD 400'), so only an amount in euros is unified
            'amount' => 'required|string|max:20',
        ];
    }

    protected function contributionRules(): array
    {
        $rules = [];
        foreach ($this->tickedContributionIds() as $id) {
            $rules[self::contributionDetailField($id)] = 'nullable|string|max:200';
        }

        return $rules;
    }

    /** The expenses claimed in the report of the trip. */
    protected function expenseRules(BusinessTrip $trip): array
    {
        $rules = [];
        foreach ($this->expenseNames($trip) as $expenseName) {
            $rules[$expenseName.'_expense_eur'] = $this->euroAmountRules($expenseName.'_expense_eur', $trip->{$expenseName.'Expense'}?->amount_eur);
            $rules[$expenseName.'_expense_not_reimburse'] = 'nullable';
            if ($trip->type === TripType::FOREIGN) {
                $rules[$expenseName.'_expense_foreign'] = 'nullable|string|max:20';
            }
        }
        $rules['expense_estimation'] = 'nullable|string|max:20';

        return $rules;
    }

    /**
     * The validated expenses in the shape TripWorkflow saves them: per expense its fields (null when not sent),
     * then the estimation and whether meals are claimed.
     */
    protected function expensesOf(BusinessTrip $trip): array
    {
        $expenses = [];
        foreach ($this->expenseNames($trip) as $expenseName) {
            $defaults = [
                $expenseName.'_expense_eur' => null,
                $expenseName.'_expense_not_reimburse' => null,
            ];
            if ($trip->type === TripType::FOREIGN) {
                $defaults[$expenseName.'_expense_foreign'] = null;
            }
            $expenses[$expenseName] = array_merge($defaults, $this->validatedPart($defaults));
        }

        return array_merge(
            $expenses,
            ['expense_estimation' => $this->validated('expense_estimation')],
            ['no_meals_reimbursed' => $this->has('no_meals_reimbursed')]
        );
    }

    /** The meals the traveller got and so may not claim, as flags for every day of the trip. */
    protected function mealDeductionsOf(BusinessTrip $trip): string
    {
        return MealDeductions::fromTicked(
            $trip->durationInDays(),
            fn (int $day, Meal $meal) => $this->has(self::MEAL_CHECKBOX_PREFIXES[$meal->value].$day)
        )->toFlags();
    }

    /** The validated destination, purpose and funding; a trip "bez náhrady" is paid from no SPP symbol at all. */
    protected function tripDetailsFrom(array $validated): array
    {
        $validated[self::WITHOUT_REIMBURSEMENT] = $this->withoutReimbursement();
        if ($validated[self::WITHOUT_REIMBURSEMENT]) {
            $validated['spp_symbol_id'] = null;
            $validated['iban'] = '';
        }

        // The type of the trip follows from the country
        $validated['type'] = (int) $validated['country_id'] === Country::getIdOf(self::HOME_COUNTRY)
            ? TripType::DOMESTIC : TripType::FOREIGN;

        return $validated;
    }

    /** The validated values of the fields the given rules check, leaving out the fields that were not sent. */
    protected function validatedPart(array $rules): array
    {
        return $this->safe()->only(array_keys($rules));
    }

    /**
     * "12 €" or "150,-" is kept as "12" or "150", so the documents print it and write it out in words
     * (QA 13. 12.); what is not an amount is left for the validation to refuse.
     */
    protected function keepEuroAmountsInOneForm(array $fields): void
    {
        foreach ($fields as $field) {
            $typed = $this->input($field);
            $amount = is_string($typed) ? EuroAmount::parse($typed) : null;
            if ($amount !== null) {
                $this->merge([$field => $amount->canonical()]);
            }
        }
    }

    protected function keepConferenceFeeInOneForm(): void
    {
        if ($this->requestsConferenceFee()) {
            $this->keepEuroAmountsInOneForm(['amount']);
        }
    }

    protected function keepExpensesInOneForm(BusinessTrip $trip): void
    {
        $this->keepEuroAmountsInOneForm(array_map(static fn (string $name) => $name.'_expense_eur', $this->expenseNames($trip)));
    }

    protected function requestsConferenceFee(): bool
    {
        return ! $this->withoutReimbursement() && $this->has(self::CONFERENCE_FEE_REQUESTED);
    }

    private function requestsReimbursement(): bool
    {
        return ! $this->withoutReimbursement() && $this->has(self::REIMBURSEMENT_REQUESTED);
    }

    /**
     * An amount typed before the check (QA 13. 12.) is kept as it is, so it does not block an unrelated correction;
     * a new or changed amount must be one.
     */
    private function euroAmountRules(string $field, ?string $stored): array
    {
        $rules = ['nullable', 'string', 'max:20'];
        if ($this->input($field) !== $stored) {
            $rules[] = new EuroAmountRule;
        }

        return $rules;
    }

    /** @return list<string> */
    private function expenseNames(BusinessTrip $trip): array
    {
        $expenses = self::USUAL_EXPENSES;
        if ($trip->conferenceFee === null) {
            $expenses[] = 'participation';
        }
        if ($trip->type === TripType::FOREIGN) {
            $expenses[] = 'advance';
        }

        return $expenses;
    }

    /** @return list<int> */
    private function tickedContributionIds(): array
    {
        return Contribution::all()->pluck('id')
            ->filter(fn (int $id) => $this->has(self::CONTRIBUTION_PREFIX.$id))
            ->values()->all();
    }

    private static function contributionDetailField(int $id): string
    {
        return self::CONTRIBUTION_PREFIX.$id.'_detail';
    }

    /** The same data with one key named differently, in the same place. */
    private static function renameKey(array $data, string $from, string $to): array
    {
        $renamed = [];
        foreach ($data as $key => $value) {
            $renamed[$key === $from ? $to : $key] = $value;
        }

        return $renamed;
    }
}
