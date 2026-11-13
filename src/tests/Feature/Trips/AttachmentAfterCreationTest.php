<?php

namespace Tests\Feature\Trips;

use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * Adding or replacing the attachment of a trip that already exists (#205).
 */
class AttachmentAfterCreationTest extends DatabaseTestCase
{
    private const OLD_FILE = 'old-invitation.pdf';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    private function formFor(BusinessTrip $trip, array $overrides = []): array
    {
        return TripForm::filledInFor($trip->user, $overrides + [
            'country_id' => $trip->country_id,
            'place' => $trip->place,
            'place_start' => $trip->place_start,
            'place_end' => $trip->place_end,
            'datetime_start' => $trip->datetime_start->format(TripForm::DATETIME_LOCAL_FORMAT),
            'datetime_end' => $trip->datetime_end->format(TripForm::DATETIME_LOCAL_FORMAT),
            'transport_id' => $trip->transport_id,
            'trip_purpose_id' => $trip->trip_purpose_id,
            'spp_symbol_id' => $trip->spp_symbol_id,
            'sofia_id' => $trip->sofia_id,
            'conclusion' => 'Správa.',
            'expense_estimation' => '',
        ]);
    }

    private function tripWithOldAttachment(): BusinessTrip
    {
        Storage::disk('uploads')->put(self::OLD_FILE, 'old');

        return BusinessTrip::factory()->create(['upload_name' => self::OLD_FILE]);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->create('new.pdf', 20, 'application/pdf');
    }

    public function test_the_traveller_adds_an_attachment_to_a_new_trip_without_one(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->put(route('trip.update', $trip), $this->formFor($trip, ['upload_name' => $this->pdf()]))
            ->assertSessionHasNoErrors();

        $this->assertNotNull($trip->fresh()->upload_name);
        Storage::disk('uploads')->assertExists($trip->fresh()->upload_name);
    }

    public function test_replacing_an_attachment_removes_the_old_file(): void
    {
        $trip = $this->tripWithOldAttachment();

        $this->actingAs($trip->user)->put(route('trip.update', $trip), $this->formFor($trip, ['upload_name' => $this->pdf()]))
            ->assertSessionHasNoErrors();

        $newName = $trip->fresh()->upload_name;
        $this->assertNotSame(self::OLD_FILE, $newName);
        Storage::disk('uploads')->assertExists($newName);
        Storage::disk('uploads')->assertMissing(self::OLD_FILE);
    }

    public function test_the_secretariat_adds_an_attachment_to_a_confirmed_trip(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('trip.update', $trip), $this->formFor($trip, ['upload_name' => $this->pdf()]))
            ->assertSessionHasNoErrors();

        $this->assertNotNull($trip->fresh()->upload_name);
        Storage::disk('uploads')->assertExists($trip->fresh()->upload_name);
    }

    public function test_a_forbidden_type_is_refused_and_the_old_attachment_stays(): void
    {
        $trip = $this->tripWithOldAttachment();

        $this->actingAs($trip->user)
            ->put(route('trip.update', $trip), $this->formFor($trip, ['upload_name' => UploadedFile::fake()->create('shell.php', 1)]))
            ->assertSessionHasErrors('upload_name');

        $this->assertSame(self::OLD_FILE, $trip->fresh()->upload_name);
        Storage::disk('uploads')->assertExists(self::OLD_FILE);
    }

    public function test_the_edit_form_offers_the_input_for_a_new_trip_of_the_traveller(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))->assertSee('name="upload_name"', false);
    }

    public function test_the_edit_form_does_not_offer_the_input_for_a_completed_trip_of_the_traveller(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))->assertDontSee('name="upload_name"', false);
    }
}
