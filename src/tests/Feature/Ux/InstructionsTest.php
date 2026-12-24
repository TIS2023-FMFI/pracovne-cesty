<?php

namespace Tests\Feature\Ux;

use App\Models\User;
use Tests\DatabaseTestCase;

/**
 * The guide inside the application describes what stage 1 added to the trip form and the report (Peter, 14. 12.).
 */
class InstructionsTest extends DatabaseTestCase
{
    public function test_the_guide_describes_the_new_trip_form_and_the_receipts(): void
    {
        $this->actingAs(User::factory()->employee()->create())->get(route('instructions'))
            ->assertOk()
            ->assertSee('<strong>Inštitúcia</strong>', false)
            ->assertSee('odkaz na udalosť alebo nahrať dokument')
            ->assertSee('<strong>spolucestujúcich</strong>', false)
            ->assertSee('<strong>Cesta bez náhrady</strong>', false)
            ->assertSee('<strong>doklady</strong>', false)
            ->assertSee('faktúru k vložnému')
            ->assertDontSee('stačte');
    }

    /** The guide is reachable by its address without logging in; it failed with a 500 before (14. 12.). */
    public function test_a_guest_reads_the_guide_without_the_secretariat_part(): void
    {
        $this->get(route('instructions'))
            ->assertOk()
            ->assertSee('Životný cyklus pracovnej cesty')
            ->assertDontSee('Návod pre sekretariát');
    }

    public function test_the_secretariat_part_is_shown_to_the_secretariat_only(): void
    {
        $this->actingAs(User::factory()->employee()->create())->get(route('instructions'))->assertDontSee('Návod pre sekretariát');
        $this->actingAs(User::factory()->secretariat()->create())->get(route('instructions'))->assertSee('Návod pre sekretariát');
    }
}
