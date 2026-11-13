<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/**
 * Adding or replacing the attachment of a trip that already exists (#205). It has its own small form,
 * so a file can be added without saving or filing anything else, and an error elsewhere never loses it.
 */
class AttachmentAfterCreationTest extends DatabaseTestCase
{
    private const OLD_FILE = 'old-invitation.pdf';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    public function test_the_traveller_adds_an_attachment_to_a_new_trip_without_one(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->attach($trip, $trip->user)->assertRedirect(route('trip.edit', $trip))->assertSessionHasNoErrors();

        $this->assertNotNull($trip->fresh()->upload_name);
        Storage::disk('uploads')->assertExists($trip->fresh()->upload_name);
    }

    public function test_the_traveller_adds_an_attachment_to_a_confirmed_trip_without_filing_the_report(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->attach($trip, $trip->user)->assertSessionHasNoErrors();

        $this->assertNotNull($trip->fresh()->upload_name);
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
    }

    public function test_replacing_an_attachment_removes_the_old_file(): void
    {
        $trip = $this->tripWithOldAttachment();

        $this->attach($trip, $trip->user)->assertSessionHasNoErrors();

        $newName = $trip->fresh()->upload_name;
        $this->assertNotSame(self::OLD_FILE, $newName);
        Storage::disk('uploads')->assertExists($newName);
        Storage::disk('uploads')->assertMissing(self::OLD_FILE);
    }

    public function test_the_secretariat_adds_an_attachment_to_a_completed_trip(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $this->attach($trip, User::factory()->admin()->create())->assertSessionHasNoErrors();

        $this->assertNotNull($trip->fresh()->upload_name);
    }

    public function test_a_forbidden_type_is_refused_and_the_old_attachment_stays(): void
    {
        $trip = $this->tripWithOldAttachment();

        $this->attach($trip, $trip->user, UploadedFile::fake()->create('shell.php', 1))->assertSessionHasErrors('upload_name');

        $this->assertSame(self::OLD_FILE, $trip->fresh()->upload_name);
        Storage::disk('uploads')->assertExists(self::OLD_FILE);
    }

    public function test_a_file_is_required(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->put(route('trip.attachment.replace', $trip), [])->assertSessionHasErrors('upload_name');
    }

    public static function statesInWhichTheTravellerCannotChangeIt(): array
    {
        return ['COMPLETED' => [TripState::COMPLETED], 'CLOSED' => [TripState::CLOSED], 'CANCELLED' => [TripState::CANCELLED]];
    }

    #[DataProvider('statesInWhichTheTravellerCannotChangeIt')]
    public function test_the_traveller_cannot_change_it_once_the_report_is_filed(TripState $state): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();

        $this->attach($trip, $trip->user)->assertForbidden();

        $this->assertNull($trip->fresh()->upload_name);
    }

    public static function finalStates(): array
    {
        return ['CLOSED' => [TripState::CLOSED], 'CANCELLED' => [TripState::CANCELLED]];
    }

    #[DataProvider('finalStates')]
    public function test_nobody_changes_it_on_a_closed_or_cancelled_trip(TripState $state): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();

        $this->attach($trip, User::factory()->admin()->create())->assertForbidden();
    }

    public function test_nobody_changes_the_attachment_of_somebody_elses_trip(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->attach($trip, User::factory()->employee()->create())->assertForbidden();
    }

    public function test_the_edit_page_offers_the_attachment_form_only_when_it_can_be_used(): void
    {
        $new = BusinessTrip::factory()->create();
        $completed = BusinessTrip::factory()->completed()->create();

        $this->actingAs($new->user)->get(route('trip.edit', $new))
            ->assertSee('action="'.route('trip.attachment.replace', $new).'"', false);
        $this->actingAs($completed->user)->get(route('trip.edit', $completed))
            ->assertDontSee('action="'.route('trip.attachment.replace', $completed).'"', false);
    }

    public function test_the_main_form_no_longer_carries_the_file(): void
    {
        $trip = BusinessTrip::factory()->create();

        $html = $this->actingAs($trip->user)->get(route('trip.edit', $trip))->getContent();

        // the file input belongs to the attachment form even though it is shown inside the page's main form
        $fileInput = substr($html, strpos($html, 'name="upload_name"'));
        $fileInput = substr($fileInput, 0, strpos($fileInput, '/>'));
        $this->assertStringContainsString('form="attachment-form"', $fileInput);
    }

    private function attach(BusinessTrip $trip, User $actor, ?UploadedFile $file = null): TestResponse
    {
        return $this->actingAs($actor)->put(route('trip.attachment.replace', $trip), [
            'upload_name' => $file ?? UploadedFile::fake()->create('new.pdf', 20, 'application/pdf'),
        ]);
    }

    private function tripWithOldAttachment(): BusinessTrip
    {
        Storage::disk('uploads')->put(self::OLD_FILE, 'old');

        return BusinessTrip::factory()->create(['upload_name' => self::OLD_FILE]);
    }
}
