<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentType;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\Contribution;
use App\Models\Country;
use App\Models\SppSymbol;
use App\Models\Transport;
use App\Models\TripPurpose;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;
use Tests\Support\PrintsDocuments;

/**
 * Golden master of the PDF documents (task 2A C): everything a document hands its LaTeX template, for one fully
 * filled trip each, compared with what the code before the refactoring handed it (snapshots/*.json).
 * Delete a snapshot to record it again, on purpose only.
 */
class PrintedDataSnapshotTest extends DatabaseTestCase
{
    use PrintsDocuments;

    private const SNAPSHOTS = __DIR__.'/snapshots';

    private const SEED = 20261215;

    /** @var array<string, mixed>|null what the last LaTeX view was given */
    private ?array $printedData = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_executable(config('laratex.binPath'))) {
            $this->markTestSkipped('pdflatex is not installed at '.config('laratex.binPath'));
        }
        $this->travelTo(Carbon::create(2026, 12, 15, 10, 30));
        fake()->seed(self::SEED);
        // Forget the unique values of earlier tests: skipping them would draw other data than the recorded
        fake()->unique(true);
        fake('sk_SK')->seed(self::SEED);
        View::composer('latex.*', fn ($view) => $this->printedData = $view->getData());
    }

    public static function documents(): array
    {
        return [
            'affidavit' => [DocumentType::FOREIGN_TRIP_AFFIDAVIT, 'foreignConfirmed'],
            'compensation agreement' => [DocumentType::COMPENSATION_AGREEMENT, 'externConfirmed'],
            'domestic report' => [DocumentType::DOMESTIC_REPORT, 'domesticCompleted'],
            'foreign report' => [DocumentType::FOREIGN_REPORT, 'foreignCompleted'],
            'trip form' => [DocumentType::TRIP_FORM, 'foreignCompleted'],
            'domestic report claiming nothing' => [DocumentType::DOMESTIC_REPORT, 'domesticClaimingNothing'],
            'compensation agreement abroad' => [DocumentType::COMPENSATION_AGREEMENT, 'externAbroadWithGranteeByHand'],
        ];
    }

    #[DataProvider('documents')]
    public function test_a_document_prints_the_same_data_as_before_the_refactoring(DocumentType $document, string $trip): void
    {
        $trip = $this->{$trip}();

        $this->printed($trip, $document, User::factory()->secretariat()->create())
            ->assertOk();

        $printed = json_encode(self::normalized($this->printedData), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n";
        $snapshot = self::SNAPSHOTS.'/'.$document->fileName().$this->snapshotSuffix().'.json';
        if (! File::exists($snapshot)) {
            if (getenv('RECORD_SNAPSHOTS') !== '1') {
                $this->fail("Snapshot missing: $snapshot. Record it by running the test with RECORD_SNAPSHOTS=1.");
            }
            File::ensureDirectoryExists(self::SNAPSHOTS);
            File::put($snapshot, $printed);
            $this->markTestIncomplete("Snapshot recorded: $snapshot");
        }

        $this->assertSame(File::get($snapshot), $printed);
    }

    /** The data set name tells the snapshots of one document apart; the first trip of each keeps the plain name. */
    private function snapshotSuffix(): string
    {
        return match ($this->dataName()) {
            'domestic report claiming nothing' => '_bez_narokov',
            'compensation agreement abroad' => '_zahranicie',
            default => '',
        };
    }

    private function domesticClaimingNothing(): BusinessTrip
    {
        $trip = $this->filled(BusinessTrip::factory()->completed(), TripTypeKind::DOMESTIC);
        $trip->update([
            'travelling_expense_id' => null, 'accommodation_expense_id' => null, 'participation_expense_id' => null,
            'other_expense_id' => null, 'meals_reimbursement' => false, 'not_reimbursed_meals' => null,
            'purpose_details' => null, 'spp_symbol_id' => null,
            'conference_fee_id' => ConferenceFee::factory()->create(['amount' => '80.00'])->id,
        ]);

        return $trip->fresh();
    }

    private function externAbroadWithGranteeByHand(): BusinessTrip
    {
        $trip = $this->filled(BusinessTrip::factory()->foreign()->confirmed(), TripTypeKind::FOREIGN, User::factory()->extern());
        $secretaryOfTheFaculty = User::factory()->employee()->create(['first_name' => 'Hana', 'last_name' => 'Ručná']);
        config(['cesty.spp_symbol_without_grantee_user_id' => $secretaryOfTheFaculty->id]);
        $trip->sppSymbol->update(['grantee' => $secretaryOfTheFaculty->id]);
        $trip->update(['purpose_details' => null]);

        return $trip->fresh();
    }

    private function foreignConfirmed(): BusinessTrip
    {
        return $this->filled(BusinessTrip::factory()->foreign()->confirmed(), TripTypeKind::FOREIGN);
    }

    private function externConfirmed(): BusinessTrip
    {
        $grantee = User::factory()->employee()->create(['first_name' => 'Eva', 'last_name' => 'Grantová']);
        $trip = $this->filled(BusinessTrip::factory()->confirmed(), TripTypeKind::DOMESTIC, User::factory()->extern());
        $trip->sppSymbol->update(['grantee' => $grantee->id]);
        $contributions = Contribution::query()->orderBy('id')->pluck('id');
        $trip->contributions()->attach([
            $contributions[0] => ['detail' => 'Prednáška o grafoch'],
            $contributions[2] => ['detail' => 'Recenzia'],
        ]);

        return $trip;
    }

    private function domesticCompleted(): BusinessTrip
    {
        $trip = $this->filled(BusinessTrip::factory()->completed(), TripTypeKind::DOMESTIC);
        $trip->update(['meals_reimbursement' => true, 'not_reimbursed_meals' => '010001100']);

        return $trip;
    }

    private function foreignCompleted(): BusinessTrip
    {
        $trip = $this->filled(BusinessTrip::factory()->foreign()->completed(), TripTypeKind::FOREIGN);
        $trip->update([
            'meals_reimbursement' => true,
            'conference_fee_id' => ConferenceFee::factory()->create([
                'amount' => '120.00', 'organiser_name' => 'Hahn PLC', 'iban' => 'ES8903211188473737407421',
            ])->id,
            'expense_estimation' => '350',
        ]);

        return $trip;
    }

    private function filled($factory, TripTypeKind $kind, $travellerFactory = null): BusinessTrip
    {
        $traveller = ($travellerFactory ?? User::factory()->employee())->create([
            'first_name' => 'Ján', 'last_name' => 'Novák', 'academic_degrees' => 'RNDr.', 'department' => 'KAI',
            'address' => 'Mlynská dolina 1, Bratislava',
        ]);

        return $factory->state(['user_id' => fn () => $traveller->id])->create([
            'sofia_id' => '2026/0457',
            'place' => 'Viedeň',
            'country_id' => $kind === TripTypeKind::FOREIGN
                ? Country::query()->where('name', 'Rakúsko')->value('id')
                : Country::getIdOf('Slovensko'),
            'transport_id' => Transport::query()->orderBy('id')->value('id'),
            'trip_purpose_id' => TripPurpose::query()->orderBy('id')->value('id'),
            'purpose_details' => 'Konferencia ICALP',
            'datetime_start' => Carbon::create(2026, 11, 2, 7, 15),
            'datetime_end' => Carbon::create(2026, 11, 4, 19, 40),
            'iban' => 'SK3112000000198742637541',
            'spp_symbol_id' => SppSymbol::factory()->active()->create([
                'spp_symbol' => 'SPP-2026-01', 'functional_region' => '0911', 'financial_centre' => '107240',
            ])->id,
            'conclusion' => 'Prednáška prijatá, kontakty nadviazané.',
        ])->fresh();
    }

    private static function normalized(mixed $value): mixed
    {
        return match (true) {
            $value instanceof CarbonInterface => $value->format('Y-m-d H:i:s'),
            is_array($value) => array_map(self::normalized(...), $value),
            is_object($value) => [get_class($value) => self::normalized((array) $value)],
            default => $value,
        };
    }
}

enum TripTypeKind
{
    case DOMESTIC;
    case FOREIGN;
}
