<?php

namespace App\ViewModels;

use App\Enums\AuditAction;
use App\Enums\TripState;
use App\Enums\TripType;
use App\Models\AuditEntry;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\Country;
use App\Models\Expense;
use App\Models\Reimbursement;
use App\Models\SppSymbol;
use App\Models\Transport;
use App\Models\TripPurpose;
use App\Models\User;
use App\Services\AbsenceApproval;
use App\Support\SlovakDate;
use App\ValueObjects\MealDeductions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The changes of a trip as the secretariat reads them (View Model): the trip itself with its expenses, conference
 * fee and refund in one list, newest first, in the words of the trip page.
 */
final class TripHistory
{
    private const LONGEST_VALUE = 200;

    private const NOBODY = 'systém';

    private const CREATED = 'pridané';

    /** Columns that say nothing to a reader: links to the records below, whose own changes are listed. */
    private const LINKS = [
        'reimbursement_id' => 'Refundácia',
        'conference_fee_id' => 'Konferenčný poplatok',
        'travelling_expense_id' => 'Cestovné',
        'accommodation_expense_id' => 'Ubytovanie',
        'participation_expense_id' => 'Vložné',
        'insurance_expense_id' => 'Poistenie',
        'other_expense_id' => 'Iné náklady',
        'allowance_expense_id' => 'Vreckové',
        'advance_expense_id' => 'Záloha',
    ];

    private const RELATED_MODELS = [
        'reimbursement_id' => Reimbursement::class,
        'conference_fee_id' => ConferenceFee::class,
    ];

    private const STORED_FILE = 'upload_name';

    private const LABELS = [
        AbsenceApproval::IN_HISTORY => 'Neprítomnosť schválená',
        'user_id' => 'Cestujúci',
        'personal_number' => 'Osobné číslo',
        'type' => 'Druh cesty',
        'country_id' => 'Štát',
        'transport_id' => 'Dopravný prostriedok',
        'place' => 'Miesto',
        'institution' => 'Inštitúcia',
        'event_url' => 'Link na udalosť',
        'upload_original_name' => 'Príloha',
        'sofia_id' => 'Identifikátor',
        'state' => 'Stav',
        'datetime_start' => 'Začiatok cesty',
        'datetime_end' => 'Koniec cesty',
        'place_start' => 'Miesto začiatku',
        'place_end' => 'Miesto konca',
        'datetime_border_crossing_start' => 'Prekročenie hraníc tam',
        'datetime_border_crossing_end' => 'Prekročenie hraníc späť',
        'trip_purpose_id' => 'Účel cesty',
        'purpose_details' => 'Špecifikácia účelu',
        'iban' => 'Číslo účtu',
        'spp_symbol_id' => 'ŠPP prvok',
        'not_reimbursed_meals' => 'Počet jedál bez nároku na stravné',
        'meals_reimbursement' => 'Nárokuje si stravné',
        'expense_estimation' => 'Odhad výdavkov druhej strany',
        'cancellation_reason' => 'Dôvod storna',
        'note' => 'Poznámka',
        'conclusion' => 'Výsledky cesty',
        'without_reimbursement' => 'Cesta bez náhrady',
        'reimbursement_date' => 'Dátum vrátenia peňazí',
        'organiser_name' => 'Názov organizácie',
        'organiser_address' => 'Adresa organizácie',
        'ico' => 'IČO',
        'amount' => 'Suma',
        'amount_eur' => 'Suma v EUR',
        'amount_foreign' => 'Suma v cudzej mene',
        'reimburse' => 'Nárokuje si preplatenie',
    ];

    /** Columns holding an id => the model and its attribute with the name. */
    private const NAMED_BY = [
        'country_id' => [Country::class, 'local_name'],
        'transport_id' => [Transport::class, 'local_name'],
        'trip_purpose_id' => [TripPurpose::class, 'local_name'],
        'spp_symbol_id' => [SppSymbol::class, 'spp_symbol'],
    ];

    private const YES_NO = ['meals_reimbursement', 'without_reimbursement', 'reimburse', AbsenceApproval::IN_HISTORY];

    private const MOMENTS = [
        'datetime_start', 'datetime_end', 'datetime_border_crossing_start', 'datetime_border_crossing_end',
    ];

    /** @var array<string, string> "class:id" of a related record => what it is to the trip */
    private array $partNames = [];

    /** @var array<string, array<string, string>> column => id => name, so a repeated value is looked up once */
    private array $names = [];

    private function __construct(private readonly BusinessTrip $trip) {}

    /** @return list<array{when: string, who: string, what: string, from: string, to: string}> */
    public static function of(BusinessTrip $trip): array
    {
        return (new self($trip))->rows();
    }

    /** @return list<array{when: string, who: string, what: string, from: string, to: string}> */
    private function rows(): array
    {
        $ofTrip = AuditEntry::whereMorphedTo('auditable', $this->trip)->get();
        $this->namePartsOfTheTrip($ofTrip);

        return $ofTrip->whereNotIn('column_name', [...array_keys(self::LINKS), self::STORED_FILE])
            ->concat($this->entriesOfTheParts())
            ->load('user')
            ->sortByDesc('id')
            ->map(fn (AuditEntry $entry) => $this->row($entry))
            ->values()->all();
    }

    /** The records the trip links to now or linked to before, which the history of the links remembers. */
    private function namePartsOfTheTrip(Collection $ofTrip): void
    {
        foreach (self::LINKS as $column => $name) {
            $links = $ofTrip->where('column_name', $column);
            $ids = $links->pluck('old_value')->concat($links->pluck('new_value'))->push($this->trip->{$column})->filter();
            foreach ($ids as $id) {
                $this->partNames[(self::RELATED_MODELS[$column] ?? Expense::class).':'.$id] = __($name);
            }
        }
    }

    /** @return Collection<int, AuditEntry> */
    private function entriesOfTheParts(): Collection
    {
        if ($this->partNames === []) {
            return new Collection;
        }

        return AuditEntry::where(function (Builder $anyPart) {
            foreach (array_keys($this->partNames) as $part) {
                [$model, $id] = explode(':', $part);
                $anyPart->orWhere(static fn (Builder $one) => $one->where('auditable_type', $model)->where('auditable_id', $id));
            }
        })->get();
    }

    /** @return array{when: string, who: string, what: string, from: string, to: string} */
    private function row(AuditEntry $entry): array
    {
        $part = $this->partNames[$entry->auditable_type.':'.$entry->auditable_id] ?? null;
        $label = $entry->action === AuditAction::CREATED ? null : __(self::LABELS[$entry->column_name] ?? (string) $entry->column_name);

        return [
            'when' => SlovakDate::dateTime($entry->created_at),
            'who' => $entry->user?->fullName() ?? __(self::NOBODY),
            'what' => implode(' – ', array_filter([$part, $label])) ?: __('Cesta'),
            'from' => $this->inWords($entry->column_name, $entry->old_value),
            'to' => $entry->action === AuditAction::CREATED ? __(self::CREATED) : $this->inWords($entry->column_name, $entry->new_value),
        ];
    }

    private function inWords(?string $column, ?string $value): string
    {
        return match (true) {
            $value === null, $value === '' => '–',
            $column === 'state' => TripState::tryFrom((int) $value)?->label() ?? $value,
            $column === 'type' => TripType::tryFrom((int) $value)?->label() ?? $value,
            $column === 'user_id' => User::find($value)?->fullName() ?? $value,
            $column === 'not_reimbursed_meals' => (string) substr_count($value, MealDeductions::DEDUCTED),
            $column === 'reimbursement_date' => SlovakDate::date(Carbon::parse($value)),
            in_array($column, self::YES_NO, true) => $value ? __('áno') : __('nie'),
            in_array($column, self::MOMENTS, true) => SlovakDate::dateTime(Carbon::parse($value)),
            isset(self::NAMED_BY[$column]) => $this->nameOf($column, $value),
            default => Str::limit($value, self::LONGEST_VALUE),
        };
    }

    private function nameOf(string $column, string $id): string
    {
        [$model, $name] = self::NAMED_BY[$column];

        return $this->names[$column][$id] ??= $model::find($id)?->{$name} ?? $id;
    }
}
