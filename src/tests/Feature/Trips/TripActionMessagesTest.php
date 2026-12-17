<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * What the person is told after each action on a trip. Pinned before the trip controller is split (2A).
 */
class TripActionMessagesTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_a_new_trip_in_time_is_reported_as_created(): void
    {
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller));

        $response->assertRedirect(route('homepage'))
            ->assertSessionHas('message', 'Pracovná cesta bola úspešne vytvorená.');
    }

    public function test_an_edit_is_reported_as_saved(): void
    {
        $trip = BusinessTrip::factory()->create();

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip), $this->unchangedFormOf($trip));

        $response->assertSessionHas('message', 'Údaje o ceste boli úspešne aktualizované.');
    }

    public function test_a_report_is_reported_as_saved(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip));

        $response->assertSessionHas('message', 'Údaje o ceste boli úspešne aktualizované.');
    }

    public function test_a_confirmation_names_the_identifier(): void
    {
        $trip = BusinessTrip::factory()->create();

        $response = $this->asSecretariat()->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042']);

        $response->assertSessionHas('message', 'Cesta bola potvrdená, identifikátor zo systému SOFIA bol priradený.');
    }

    public function test_a_cancellation_is_reported(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $response = $this->asSecretariat()->put(route('trip.cancel', $trip));

        $response->assertSessionHas('message', 'Cesta bola úspešne stornovaná.');
    }

    public function test_a_cancellation_request_is_reported(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $response = $this->actingAs($trip->user)
            ->put(route('trip.request-cancel', $trip), ['cancellation_reason' => 'Konferencia bola zrušená.']);

        $response->assertSessionHas('message', 'Žiadosť o storno bola úspešne odoslaná.');
    }

    public function test_closing_says_nothing_can_be_changed_any_more(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $response = $this->asSecretariat()->put(route('trip.close', $trip));

        $response->assertSessionHas('message', 'Stav cesty bol zmenený na Spracovaná. Na ceste už nie je možné vykonať žiadne zmeny.');
    }

    public function test_a_note_is_reported_as_added(): void
    {
        $trip = BusinessTrip::factory()->create();

        $response = $this->actingAs($trip->user)->put(route('trip.add-comment', $trip), ['note' => 'Letenku kupujem sám.']);

        $response->assertSessionHas('message', 'Poznámka bola pridaná.');
    }

    /** @return array<string, array{TripState, string, array<string, string>, string}> */
    public static function actionsTheStateDoesNotAllow(): array
    {
        return [
            'confirm' => [TripState::CONFIRMED, 'trip.confirm', ['sofia_id' => '2026-0042'], 'Potvrdiť možno len novú cestu.'],
            'cancel' => [TripState::COMPLETED, 'trip.cancel', [], 'Stornovať možno len cestu, ku ktorej ešte nebola podaná správa.'],
            'close' => [TripState::CONFIRMED, 'trip.close', [], 'Ako spracovanú možno označiť len ukončenú cestu.'],
            'correct' => [TripState::CANCELLED, 'trip.update', [], 'V tomto stave už cestu nie je možné upraviť.'],
        ];
    }

    #[DataProvider('actionsTheStateDoesNotAllow')]
    public function test_a_refused_action_says_why_in_slovak(TripState $state, string $route, array $form, string $message): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();

        $this->asSecretariat()->put(route($route, $trip), $form)->assertSessionHasErrors(['state' => $message]);
    }

    public function test_a_refused_cancellation_request_says_why_in_slovak(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $this->actingAs($trip->user)
            ->put(route('trip.request-cancel', $trip), ['cancellation_reason' => 'Neskoro.'])
            ->assertSessionHasErrors(['state' => 'O storno možno požiadať len pri novej alebo potvrdenej ceste.']);
    }

    private function asSecretariat(): static
    {
        return $this->actingAs(User::factory()->secretariat()->create());
    }

    private function unchangedFormOf(BusinessTrip $trip): array
    {
        return TripForm::filledInFor($trip->user, [
            'country_id' => $trip->country_id,
            'place' => $trip->place,
            'place_start' => $trip->place_start,
            'place_end' => $trip->place_end,
            'datetime_start' => $trip->datetime_start->format(TripForm::DATETIME_LOCAL_FORMAT),
            'datetime_end' => $trip->datetime_end->format(TripForm::DATETIME_LOCAL_FORMAT),
            'transport_id' => $trip->transport_id,
            'trip_purpose_id' => $trip->trip_purpose_id,
            'spp_symbol_id' => $trip->spp_symbol_id,
            'expense_estimation' => '',
        ]);
    }
}
