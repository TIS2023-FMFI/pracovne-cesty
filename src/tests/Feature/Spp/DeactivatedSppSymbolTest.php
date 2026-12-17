<?php

namespace Tests\Feature\Spp;

use App\Enums\DocumentType;
use App\Enums\SppStatus;
use App\Models\BusinessTrip;
use App\Models\SppSymbol;
use App\Models\User;
use Tests\DatabaseTestCase;
use Tests\Support\PdfText;
use Tests\Support\TripForm;

/**
 * What deactivating an SPP symbol (e.g. the empty placeholder used for "filled in by hand") does to the
 * trips that already use it: nothing, except that new trips can no longer choose it.
 */
class DeactivatedSppSymbolTest extends DatabaseTestCase
{
    private SppSymbol $symbol;

    private BusinessTrip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->symbol = SppSymbol::factory()->active()->create(['spp_symbol' => 'X-PLACEHOLDER']);
        $this->trip = BusinessTrip::factory()->completed()->create(['spp_symbol_id' => $this->symbol->id]);

        $this->actingAs(User::factory()->secretariat()->create())->put(route('spp.deactivate'), ['spp' => $this->symbol->id]);
        $this->assertSame(SppStatus::DEACTIVATED, $this->symbol->fresh()->status);
    }

    public function test_the_trip_keeps_its_symbol(): void
    {
        $this->assertSame($this->symbol->id, $this->trip->fresh()->spp_symbol_id);
    }

    public function test_the_trip_page_still_offers_and_selects_it(): void
    {
        $this->actingAs($this->trip->user)->get(route('trip.edit', $this->trip))
            ->assertOk()
            ->assertSee('value="'.$this->symbol->id.'" selected', false);
    }

    public function test_the_trip_can_still_be_saved_with_it(): void
    {
        $this->actingAs(User::factory()->secretariat()->create())->put(route('trip.update', $this->trip), TripForm::filledInFor($this->trip->user, [
            'country_id' => $this->trip->country_id,
            'spp_symbol_id' => $this->symbol->id,
            'sofia_id' => $this->trip->sofia_id,
            'conclusion' => $this->trip->conclusion,
            'expense_estimation' => '',
            'place' => 'Zmenené miesto',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('Zmenené miesto', $this->trip->fresh()->place);
        $this->assertSame($this->symbol->id, $this->trip->fresh()->spp_symbol_id);
    }

    public function test_its_documents_print_as_before(): void
    {
        if (! is_executable(config('laratex.binPath')) || ! PdfText::isAvailable()) {
            $this->markTestSkipped('Needs pdflatex and pdftotext.');
        }

        $text = PdfText::of($this->actingAs($this->trip->user)
            ->get(route('trip.export', ['trip' => $this->trip, 'fileType' => DocumentType::DOMESTIC_REPORT->value]))
            ->assertOk());

        $this->assertStringContainsString('X-PLACEHOLDER', $text);
    }

    public function test_a_new_trip_can_no_longer_choose_it(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->get(route('trip.create'))
            ->assertDontSee('X-PLACEHOLDER');
    }
}
