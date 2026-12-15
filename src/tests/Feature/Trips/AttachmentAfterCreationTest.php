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
 * Adding or replacing the attachment of a trip that already exists (#205). It has its own
 * request, sent as soon as a file is chosen, so nothing else is saved or filed with it. A saved attachment
 * is never removed, only replaced by a new one.
 */
class AttachmentAfterCreationTest extends DatabaseTestCase
{
    private const OLD_FILE = 'old-invitation.pdf';

    private const OLD_NAME = 'Pozvánka Brno.pdf';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    public function test_the_traveller_adds_an_attachment_to_a_new_trip_without_one(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->attach($trip, $trip->user)->assertOk()->assertExactJson([
            'url' => route('trip.attachment', $trip),
            'name' => 'new.pdf',
        ]);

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

        $this->attach($trip, User::factory()->secretariat()->create())->assertSessionHasNoErrors();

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

        $this->attach($trip, User::factory()->secretariat()->create())->assertForbidden();
    }

    public function test_nobody_changes_the_attachment_of_somebody_elses_trip(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->attach($trip, User::factory()->employee()->create())->assertForbidden();
    }

    public function test_the_edit_page_offers_the_upload_only_when_it_can_be_used(): void
    {
        $new = BusinessTrip::factory()->create();
        $completed = BusinessTrip::factory()->completed()->create();

        $this->actingAs($new->user)->get(route('trip.edit', $new))
            ->assertSee('data-attachment-url="'.route('trip.attachment.replace', $new).'"', false);
        $this->actingAs($completed->user)->get(route('trip.edit', $completed))
            ->assertDontSee('data-attachment-input', false);
    }

    public function test_the_edit_page_links_the_saved_attachment_and_offers_no_removal(): void
    {
        $trip = $this->tripWithOldAttachment();

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))
            ->assertSee('href="'.route('trip.attachment', $trip).'"', false)
            ->assertSee('Pozvánka Brno.pdf')
            ->assertSee('Nahrať nový súbor')
            ->assertDontSee('data-attachment-remove', false);
    }

    public function test_an_attachment_stored_without_its_name_is_shown_by_its_kind(): void
    {
        $trip = $this->tripWithOldAttachment(null);

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))->assertSee('Príloha (PDF)');
        $this->actingAs($trip->user)->get(route('trip.attachment', $trip))->assertDownload(self::OLD_FILE);
    }

    public function test_the_attachment_is_downloaded_under_its_original_name(): void
    {
        $trip = $this->tripWithOldAttachment();

        $response = $this->actingAs($trip->user)->get(route('trip.attachment', $trip))->assertOk();

        $this->assertStringContainsString("filename*=utf-8''".rawurlencode(self::OLD_NAME), $response->headers->get('Content-Disposition'));
    }

    public function test_replacing_an_attachment_replaces_its_name(): void
    {
        $trip = $this->tripWithOldAttachment();

        $this->attach($trip, $trip->user, UploadedFile::fake()->create('Program konferencie.pdf', 20, 'application/pdf'));

        $this->assertSame('Program konferencie.pdf', $trip->fresh()->upload_original_name);
    }

    public function test_a_name_too_long_to_keep_is_refused(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->attach($trip, $trip->user, UploadedFile::fake()->create(str_repeat('a', 252).'.pdf', 20, 'application/pdf'))
            ->assertSessionHasErrors('upload_name');

        $this->assertNull($trip->fresh()->upload_name);
    }

    public function test_the_edit_page_says_when_there_is_no_attachment(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))->assertSee('Žiadny súbor nebol nahraný');
    }

    public function test_the_main_form_does_not_carry_the_file(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))->assertDontSee('name="upload_name"', false);
    }

    public function test_the_new_trip_form_lets_the_chosen_file_be_removed_before_saving(): void
    {
        $this->actingAs(User::factory()->employee()->create())->get(route('trip.create'))
            ->assertSee('name="upload_name"', false)
            ->assertSee('data-attachment-remove', false);
    }

    private function attach(BusinessTrip $trip, User $actor, ?UploadedFile $file = null): TestResponse
    {
        return $this->actingAs($actor)->put(route('trip.attachment.replace', $trip), [
            'upload_name' => $file ?? UploadedFile::fake()->create('new.pdf', 20, 'application/pdf'),
        ]);
    }

    private function tripWithOldAttachment(?string $originalName = self::OLD_NAME): BusinessTrip
    {
        Storage::disk('uploads')->put(self::OLD_FILE, 'old');

        return BusinessTrip::factory()->create(['upload_name' => self::OLD_FILE, 'upload_original_name' => $originalName]);
    }
}
