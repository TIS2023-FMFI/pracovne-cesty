<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentType;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\User;
use Tests\DatabaseTestCase;
use Tests\Support\PdfText;

/**
 * "Formulár cesty" (1.6.4): all data of a trip on paper, printed from the current data and not kept.
 * It replaces printing the web page, which the secretariat did for lack of a history.
 */
class TripFormDocumentTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! is_executable(config('laratex.binPath'))) {
            $this->markTestSkipped('pdflatex is not installed at '.config('laratex.binPath'));
        }
    }

    public function test_the_trip_page_offers_the_form_in_every_state(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))
            ->assertSee(route('trip.export', ['trip' => $trip, 'fileType' => DocumentType::TRIP_FORM->value]), false);
    }

    public function test_the_form_holds_the_data_of_the_trip(): void
    {
        $colleague = User::factory()->employee()->create(['first_name' => 'Eva', 'last_name' => 'Kolegová']);
        $trip = BusinessTrip::factory()->completed()->create([
            'place' => 'Viedeň', 'institution' => 'TU Wien', 'purpose_details' => 'Prednáška o grafoch',
            'conclusion' => 'Cesta splnila účel.', 'iban' => 'SK3112000000198742637541',
        ]);
        $trip->companions()->attach($colleague);

        $text = $this->print($trip);

        foreach (['Formulár cesty', 'Viedeň', 'TU Wien', 'Prednáška o grafoch', 'Cesta splnila účel.',
                     'SK3112000000198742637541', 'Eva Kolegová', $trip->user->last_name] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_a_long_report_continues_on_the_next_page(): void
    {
        $trip = BusinessTrip::factory()->completed()->create([
            'conclusion' => str_repeat('Dlhý záver cesty s mnohými podrobnosťami. ', 110).'KONIECZÁVERU',
        ]);

        $this->assertStringContainsString('KONIECZÁVERU', $this->print($trip));
    }

    public function test_the_form_lists_the_expenses_the_trip_page_offers(): void
    {
        $domestic = BusinessTrip::factory()->completed()->create(['conference_fee_id' => ConferenceFee::factory()]);

        $text = $this->print($domestic);

        $this->assertStringNotContainsString('Poistenie', $text, 'insurance is offered only abroad');
        $this->assertSame(3, substr_count($text, 'Vložné'), 'a prepaid fee is no expense of the report');
    }

    public function test_only_who_may_see_the_trip_prints_its_form(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs(User::factory()->employee()->create())
            ->get(route('trip.export', ['trip' => $trip, 'fileType' => DocumentType::TRIP_FORM->value]))
            ->assertForbidden();
    }

    private function print(BusinessTrip $trip): string
    {
        return PdfText::of($this->actingAs($trip->user)
            ->get(route('trip.export', ['trip' => $trip, 'fileType' => DocumentType::TRIP_FORM->value]))->assertOk());
    }
}
