<?php

namespace Tests\Feature\Ux;

use App\Enums\SppStatus;
use App\Models\BusinessTrip;
use App\Models\Reimbursement;
use App\Models\SppSymbol;
use App\Models\Transport;
use App\Models\TripPurpose;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/**
 * Golden master of the choices the trip forms offer (task 2A D): every select and checkbox of the new-trip
 * form and the trip page, for the traveller and the secretariat, recorded on the code before the queries
 * moved out of the templates (snapshots/*.json). Values are ids, so only labels and what is selected count.
 */
class TripFormOptionsSnapshotTest extends DatabaseTestCase
{
    private const SNAPSHOTS = __DIR__.'/snapshots';

    private User $traveller;

    private BusinessTrip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        fake()->seed(20261215);
        fake('sk_SK')->seed(20261215);

        $this->traveller = User::factory()->employee()->create(['first_name' => 'Ján', 'last_name' => 'Novák', 'academic_degrees' => 'Dr., MSDr.']);
        $grantee = User::factory()->employee()->create(['first_name' => 'Eva', 'last_name' => 'Grantová', 'academic_degrees' => 'doc. RNDr.']);
        User::factory()->employee()->create(['first_name' => 'Adam', 'last_name' => 'Kolega']);
        User::factory()->extern()->create(['first_name' => 'Zora', 'last_name' => 'Externá']);
        User::factory()->employee()->inactive()->create(['first_name' => 'Peter', 'last_name' => 'Neaktívny']);

        SppSymbol::factory()->active()->create(['spp_symbol' => 'A-AKTIVNY', 'agency' => 'APVV', 'acronym' => 'GRAF', 'grantee' => $grantee->id]);
        SppSymbol::factory()->active()->create(['spp_symbol' => 'B-BEZ-SKRATIEK', 'agency' => null, 'acronym' => null, 'grantee' => $this->traveller->id]);
        $inactive = SppSymbol::factory()->create(['spp_symbol' => 'C-NEAKTIVNY', 'agency' => 'VEGA', 'acronym' => null, 'grantee' => $grantee->id, 'status' => SppStatus::DEACTIVATED]);
        $inactiveForReimbursement = SppSymbol::factory()->create(['spp_symbol' => 'D-NEAKTIVNY-NAHRADY', 'agency' => 'Bartell-Gottlieb', 'acronym' => 'Y-8397', 'status' => SppStatus::DEACTIVATED, 'grantee' => $grantee->id]);

        $hiddenTransport = Transport::query()->where('user_visible', 0)->orderBy('id')->value('id');
        $this->trip = BusinessTrip::factory()->for($this->traveller)->create([
            'transport_id' => $hiddenTransport,
            'trip_purpose_id' => TripPurpose::query()->orderBy('id')->value('id'),
            'spp_symbol_id' => $inactive->id,
            'reimbursement_id' => Reimbursement::factory()->create(['spp_symbol_id' => $inactiveForReimbursement->id])->id,
        ]);
    }

    public static function pages(): array
    {
        return [
            'new trip, traveller' => ['nova_cesta_cestujuci'],
            'new trip for a traveller, secretariat' => ['nova_cesta_sekretariat'],
            'trip page, traveller' => ['stranka_cesty_cestujuci'],
            'trip page, secretariat' => ['stranka_cesty_sekretariat'],
        ];
    }

    #[DataProvider('pages')]
    public function test_a_form_offers_the_same_choices_as_before(string $page): void
    {
        $secretariat = User::factory()->secretariat()->create(['first_name' => 'Sára', 'last_name' => 'Sekretárka']);
        $response = match ($page) {
            'nova_cesta_cestujuci' => $this->actingAs($this->traveller)->get(route('trip.create')),
            'nova_cesta_sekretariat' => $this->actingAs($secretariat)->get(route('trip.create', ['user' => $this->traveller->id])),
            'stranka_cesty_cestujuci' => $this->actingAs($this->traveller)->get(route('trip.edit', $this->trip)),
            'stranka_cesty_sekretariat' => $this->actingAs($secretariat)->get(route('trip.edit', $this->trip)),
        };

        $offered = json_encode($this->choices($response->assertOk()->getContent()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n";
        $snapshot = self::SNAPSHOTS."/$page.json";
        if (! File::exists($snapshot)) {
            if (getenv('RECORD_SNAPSHOTS') !== '1') {
                $this->fail("Snapshot missing: $snapshot. Record it by running the test with RECORD_SNAPSHOTS=1.");
            }
            File::put($snapshot, $offered);
            $this->markTestIncomplete("Snapshot recorded: $snapshot");
        }

        $this->assertSame(File::get($snapshot), $offered);
    }

    /** @return array<string, list<string>> select or checkbox name => its labels, "* " before the selected ones */
    private function choices(string $html): array
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($document);
        $choices = [];

        foreach ($xpath->query('//select') as $select) {
            foreach ($xpath->query('.//option', $select) as $option) {
                $choices['select '.$select->getAttribute('name')][] = ($option->hasAttribute('selected') ? '* ' : '').trim($option->textContent);
            }
        }
        foreach ($xpath->query('//input[@type="checkbox"]') as $checkbox) {
            $label = $xpath->query('//label[@for="'.$checkbox->getAttribute('id').'"]')->item(0);
            $choices['checkbox '.$checkbox->getAttribute('name')][] = ($checkbox->hasAttribute('checked') ? '* ' : '')
                .trim(preg_replace('/\s+/u', ' ', $label?->textContent ?? $checkbox->getAttribute('value')));
        }

        return $choices;
    }
}
