<?php

namespace App\Models;

use App\Casts\NormalizedIban;
use App\Enums\TripState;
use App\Enums\TripType;
use App\ValueObjects\MealDeductions;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessTrip extends Model
{
    use HasFactory;

    protected $casts = [
        'type' => TripType::class,
        'state' => TripState::class,
        'iban' => NormalizedIban::class,

        'datetime_start' => 'datetime',
        'datetime_end' => 'datetime',

        'datetime_border_crossing_start' => 'datetime',
        'datetime_border_crossing_end' => 'datetime',

        'meals_reimbursement' => 'boolean',
        'without_reimbursement' => 'boolean',
        'is_template' => 'boolean'
    ];

    protected $fillable = [
        'user_id', 'personal_number', 'type', 'country_id', 'transport_id', 'place', 'institution', 'event_url', 'upload_name', 'upload_original_name', 'sofia_id',
        'state', 'datetime_start', 'datetime_end', 'place_start', 'place_end', 'datetime_border_crossing_start',
        'datetime_border_crossing_end', 'trip_purpose_id', 'purpose_details', 'iban', 'conference_fee_id',
        'reimbursement_id', 'spp_symbol_id', 'spp_symbol_id_2', 'spp_symbol_id_3', 'amount_eur', 'amount_eur_2',
        'amount_eur_3', 'travelling_expense_id', 'accommodation_expense_id',
        'participation_expense_id', 'insurance_expense_id', 'other_expense_id', 'allowance_expense_id',
        'advance_expense_id', 'not_reimbursed_meals', 'meals_reimbursement', 'expense_estimation',
        'cancellation_reason', 'note', 'conclusion', 'is_template', 'without_reimbursement'
    ];

    /** The report is due this many days after the trip ends, as the Compensation Agreement states (O42). */
    public const REPORT_DUE_DAYS = 10;

    public function reportDueOn(): CarbonInterface
    {
        return $this->datetime_end->copy()->addDays(self::REPORT_DUE_DAYS);
    }

    /**
     * Number of calendar days the trip touches, the first and the last included.
     */
    public function durationInDays(): int
    {
        return CarbonPeriod::create(
            $this->datetime_start->copy()->startOfDay(),
            '1 day',
            $this->datetime_end->copy()->startOfDay()
        )->count();
    }

    /**
     * The meals the traveller does not claim, fitted to the current length of the trip.
     */
    public function mealDeductions(): MealDeductions
    {
        return MealDeductions::fromFlags($this->not_reimbursed_meals, $this->durationInDays());
    }

    /** The companion's own trip at the same time, if they entered one (a cancelled one does not count). */
    public function tripOfCompanionAtTheSameTime(User $companion): ?self
    {
        return $companion->businessTrips()
            ->where('state', '!=', TripState::CANCELLED)
            ->where('datetime_start', '<=', $this->datetime_end)
            ->where('datetime_end', '>=', $this->datetime_start)
            ->orderBy('datetime_start')
            ->first();
    }

    // Foreign relationships

    /** Receipts for the expenses (release 1.8), oldest first within each kind. */
    public function receipts(): HasMany
    {
        return $this->hasMany(ExpenseReceipt::class)->orderBy('kind')->orderBy('id');
    }

    /**
     * Colleagues travelling along (1.7.8); the joint trip of stage 3 groups trips by them.
     */
    public function companions(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'business_trip_companions')->withTimestamps()
            ->orderBy('last_name')->orderBy('first_name');
    }

    /**
     * Get the user associated with the business trip
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the destination country of the business trip
     *
     * @return BelongsTo
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /**
     * Get the means of transport used for the business trip
     *
     * @return BelongsTo
     */
    public function transport(): BelongsTo
    {
        return $this->belongsTo(Transport::class);
    }

    /**
     * Get the purpose of the business trip
     *
     * @return BelongsTo
     */
    public function tripPurpose(): BelongsTo
    {
        return $this->belongsTo(TripPurpose::class);
    }

    /**
     * Get the conference fee associated with the business trip
     *
     * @return BelongsTo
     */
    public function conferenceFee(): BelongsTo
    {
        return $this->belongsTo(ConferenceFee::class);
    }

    /**
     * Get the reimbursement record associated with the business trip
     *
     * @return BelongsTo
     */
    public function reimbursement(): BelongsTo
    {
        return $this->belongsTo(Reimbursement::class);
    }

    /**
     * Get the SPP symbol associated with the business trip
     *
     * @return BelongsTo
     */
    public function sppSymbol(): BelongsTo
    {
        return $this->belongsTo(SppSymbol::class);
    }

    /**
     * Get the travelling expense of the business trip
     *
     * @return BelongsTo
     */
    public function travellingExpense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'travelling_expense_id');
    }

    /**
     * Get the accommodation expense of the business trip
     *
     * @return BelongsTo
     */
    public function accommodationExpense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'accommodation_expense_id');
    }

    /**
     * Get the participation fee expense of the business trip
     *
     * @return BelongsTo
     */
    public function participationExpense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'participation_expense_id');
    }

    /**
     * Get the insurance expense of the business trip
     *
     * @return BelongsTo
     */
    public function insuranceExpense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'insurance_expense_id');
    }

    /**
     * Get the other expense of the business trip
     *
     * @return BelongsTo
     */
    public function otherExpense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'other_expense_id');
    }

    /**
     * Get the allowance expense of the business trip
     *
     * @return BelongsTo
     */
    public function allowanceExpense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'allowance_expense_id');
    }

    /**
     * Get the advance payment expense of the business trip
     *
     * @return BelongsTo
     */
    public function advanceExpense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'advance_expense_id');
    }

    /**
     * Get the contributions associated with the business trip
     *
     * @return BelongsToMany
     */
    public function contributions(): BelongsToMany
    {
        return $this->belongsToMany(Contribution::class, TripContribution::class)
            ->withPivot(['detail', 'created_at', 'updated_at']);
    }


    // Accessors

    /**
     * Get all business trip records
     *
     * @param array|string $columns
     * @return Builder
     */
    public static function getAll(array|string $columns = ['*']): Builder
    {
        return self::select($columns);
    }

    /**
     * Get all business trips in the specified state
     *
     * @param TripState $state
     * @param array|string $columns
     * @return Builder
     */
    protected static function getByState(TripState $state, array|string $columns = ['*']): Builder
    {
        return self::select($columns)
            ->where('state', $state);
    }

    /**
     * The current trips (QA 13. 12.): starting this year or later, or not finished yet, so a trip planned for
     * next year shows as soon as it is added and last year's trip stays until it is closed or cancelled.
     */
    public function scopeCurrent(Builder $query): void
    {
        $finalStates = array_filter(TripState::cases(), static fn (TripState $state) => $state->isFinal());

        $query->where(static function (Builder $current) use ($finalStates) {
            $current->where('datetime_start', '>=', now()->startOfYear())
                ->orWhereNotIn('state', $finalStates);
        });
    }

    /**
     * Get all the unconfirmed business trips from the database
     *
     * @param array|string $columns
     * @return Builder
     */
    public static function unconfirmed(array|string $columns = ['*']): Builder
    {
        return self::getByState(TripState::NEW);
    }

    /**
     * Get all the unaccounted (i.e. completed but not closed) business trips
     * from the database
     *
     * @param array|string $columns
     * @return Builder
     */
    public static function unaccounted(array|string $columns = ['*']): Builder
    {
        return self::getByState(TripState::COMPLETED);
    }

    /**
     * Get the confirmed business trips that ended on the given calendar day
     * and still wait for the traveller's report
     *
     * @param CarbonInterface $day
     * @return Builder
     */
    public static function awaitingReportEndedOn(CarbonInterface $day): Builder
    {
        return self::getByState(TripState::CONFIRMED)
            ->whereDate('datetime_end', '=', $day);
    }

    /**
     * Get all business trips of the specified type
     *
     * @param TripType $type
     * @param array|string $columns
     * @return Builder
     */
    protected static function getByType(TripType $type, array|string $columns = ['*']): Builder
    {
        return self::select($columns)
            ->where('type', $type);
    }

    /**
     * Get domestic business trips
     *
     * @param array|string $columns
     * @return Builder
     */
    public static function domestic(array|string $columns = ['*']): Builder
    {
        return self::getByType(TripType::DOMESTIC, $columns);
    }

    /**
     * Get foreign business trips
     *
     * @param array|string $columns
     * @return Builder
     */
    public static function foreign(array|string $columns = ['*']): Builder
    {
        return self::getByType(TripType::FOREIGN, $columns);
    }

    /**
     * Check if a given sofia_id already exists in the database.
     * Allow for duplicates of the value '0000'.
     *
     * @param $sofiaId
     * @param $tripId
     * @return boolean
     */
    public static function isDuplicateSofiaId($sofiaId, $tripId = null)
    {
        // Allow multiple '0000' values
        if ($sofiaId === '0000') {
            return false;
        }

        // Check for duplicates, excluding the current trip ID (for updates)
        return self::where('sofia_id', $sofiaId)
            ->when($tripId, function ($query, $tripId) {
                $query->where('id', '!=', $tripId);
            })
            ->exists();
    }

     /**
     * Checks if there is another trip in database with same user id, place, start date and end date
     * that is not cancelled
     *
     * @param int $user_id
     * @param string $place
     * @param string $datetime_start
     * @param string $datetime_end
     * @return boolean
     */
     public static function isDuplicate(int $user_id, string $place, string $datetime_start, string $datetime_end)
     {
         $duplicates = self::select()
         ->where('user_id', $user_id)
         ->where('place', $place)
         ->whereDate('datetime_start', $datetime_start)
         ->whereDate('datetime_end', $datetime_end)
         ->where('state', '!=', TripState::CANCELLATION_REQUEST)
         ->where('state', '!=', TripState::CANCELLED)->get();
          return count($duplicates) > 0;
     }

    public function hasAttachment(): bool
    {
        return filled($this->upload_name);
    }

    /** Attachments stored before 1.7.11 have no original name, their kind stands for it: "Príloha (PDF)". */
    public function attachmentLabel(): string
    {
        return $this->upload_original_name ?? 'Príloha ('.mb_strtoupper(pathinfo((string) $this->upload_name, PATHINFO_EXTENSION)).')';
    }
}
