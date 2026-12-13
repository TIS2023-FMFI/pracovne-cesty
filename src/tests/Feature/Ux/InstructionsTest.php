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
}
