<?php

namespace Tests\Feature\Access;

use App\Enums\ReceiptKind;
use App\Models\BusinessTrip;
use App\Models\User;
use Tests\DatabaseTestCase;

/** The management looks at everybody's trips without changing anything on them. */
class ManagementViewTest extends DatabaseTestCase
{
    private const ADDRESS = 'Tajná 7, Bratislava';

    private const IBAN = 'SK3112000000198742637541';

    private const RECEIPT = 'blocek-z-hotela.pdf';

    private User $management;

    private BusinessTrip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->management = User::factory()->management()->create();
        $this->trip = $this->reportedTripOf(User::factory()->employee()->create(['address' => self::ADDRESS]));
    }

    public function test_they_see_the_whole_trip_and_are_offered_no_change(): void
    {
        $this->actingAs($this->management)->get(route('trip.edit', $this->trip))->assertOk()
            ->assertSee($this->trip->place)
            ->assertSee(self::ADDRESS)
            ->assertSee(self::IBAN)
            ->assertSee(self::RECEIPT)
            ->assertSee('Dokumenty na stiahnutie')
            ->assertDontSee('Pridať doklad')
            ->assertDontSee('Poznámka k ceste')
            ->assertDontSee('Potvrdiť údaje')
            ->assertDontSee('Stornova')
            ->assertDontSee('type="submit"', false)
            ->assertDontSee('data-form-draft=', false);
    }

    public function test_their_own_trip_is_like_anybody_elses(): void
    {
        $own = $this->reportedTripOf($this->management);

        $this->actingAs($this->management)->get(route('trip.edit', $own))
            ->assertSee(self::RECEIPT)
            ->assertSee('Žiadosť o storno')
            ->assertSee('Potvrdiť údaje');
    }

    public function test_they_list_everybodys_trips_without_managing_people(): void
    {
        $this->actingAs($this->management)->get(route('homepage', ['year' => 'all', 'user' => $this->trip->user_id]))
            ->assertOk()
            ->assertSee($this->trip->place)
            ->assertDontSee('Deaktivovať účet')
            ->assertDontSee('Poslať pozvánky')
            ->assertDontSee('ako '.$this->trip->user->fullName());
    }

    private function reportedTripOf(User $traveller): BusinessTrip
    {
        $trip = BusinessTrip::factory()->for($traveller)->confirmed()->create(['iban' => self::IBAN]);
        $trip->receipts()->create([
            'kind' => ReceiptKind::TRAVELLING, 'original_name' => self::RECEIPT, 'stored_path' => 'receipts/x.pdf',
            'size_bytes' => 1, 'uploaded_by' => $traveller->id,
        ]);

        return $trip;
    }
}
