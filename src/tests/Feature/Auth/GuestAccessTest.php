<?php

namespace Tests\Feature\Auth;

use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\DatabaseTestCase;

/**
 * A link from an e-mail or the way back from an expired page reaches a logged-out traveller:
 * the login comes first, then the page they wanted, not a bare "403 User is not logged in".
 */
class GuestAccessTest extends DatabaseTestCase
{
    public function test_a_guest_opening_a_trip_is_asked_to_log_in(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->get(route('trip.edit', $trip))
            ->assertRedirect(route('homepage'))
            ->assertSessionHas('warning', 'Na zobrazenie tejto stránky sa najprv prihláste.');
    }

    public function test_after_logging_in_the_guest_lands_on_the_page_they_wanted(): void
    {
        $traveller = User::factory()->extern()->create(['password' => Hash::make('local-secret')]);
        $trip = BusinessTrip::factory()->for($traveller)->create();
        $this->get(route('trip.edit', $trip));

        $this->post(route('user.login'), ['username' => $traveller->username, 'password' => 'local-secret'])
            ->assertRedirect(route('trip.edit', $trip));
    }

    public function test_a_guest_opening_an_admin_page_is_asked_to_log_in(): void
    {
        $this->get(route('spp.manage'))->assertRedirect(route('homepage'));
    }

    public function test_a_traveller_on_someone_elses_trip_gets_a_page_in_slovak(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs(User::factory()->employee()->create())->get(route('trip.edit', $trip))
            ->assertForbidden()
            ->assertSee('Na túto stránku nemáte prístup.')
            ->assertDontSee('This action is unauthorized');
    }

    public function test_the_request_to_log_in_does_not_cover_the_login_form(): void
    {
        $this->withSession(['warning' => 'Najprv sa prihláste.'])->get(route('homepage'))
            ->assertSee('Najprv sa prihláste.')
            ->assertDontSee('fixed-top');
    }
}
