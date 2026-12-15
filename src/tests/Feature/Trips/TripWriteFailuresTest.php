<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\PritomnostAbsence;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * What happens when writing to Pritomnost or to the trip itself fails. The write to Pritomnost stays
 * synchronous (decided 14 Dec 2026): the secretariat learns about a failure at once. Pinned before 2A.
 */
class TripWriteFailuresTest extends DatabaseTestCase
{
    private const IDENTIFIER = '2026-0042';

    /** Personal number of the person who approves absences in Pritomnost, as set on the production server. */
    private const ABSENCE_APPROVER_PERSONAL_ID = '10700490';

    private const APPROVAL_REQUEST_TEMPLATE = 'emails.synced_trip_request_admin';

    private const CONFIRMATION_TEMPLATE = 'emails.sign_request_user';

    private User $secretariat;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->secretariat = User::factory()->secretariat()->create();
    }

    public function test_a_failed_write_to_pritomnost_still_confirms_the_trip_and_says_so(): void
    {
        $trip = $this->tripOfSomebodyKnownToPritomnost();
        PritomnostUser::factory()->create(['personal_id' => self::ABSENCE_APPROVER_PERSONAL_ID]);
        $this->failWritesTo('dochadzka', 'absence');

        $response = $this->confirm($trip);

        $response->assertRedirect(route('trip.edit', $trip))
            ->assertSessionHas('message', 'Cestu sa nepodarilo zosynchronizovať s dochádzkovým systémom.');
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
        $this->assertSame(self::IDENTIFIER, $trip->fresh()->sofia_id);
        $this->assertSame(0, PritomnostAbsence::count());
        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->viewTemplate === self::CONFIRMATION_TEMPLATE);
        Mail::assertNotSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->viewTemplate === self::APPROVAL_REQUEST_TEMPLATE);
    }

    public function test_without_an_absence_approver_in_pritomnost_the_trip_is_confirmed_and_nobody_is_asked(): void
    {
        $trip = $this->tripOfSomebodyKnownToPritomnost();

        $response = $this->confirm($trip);

        $response->assertSessionHas('message', 'Cesta bola potvrdená, identifikátor zo systému SOFIA bol priradený.');
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
        $this->assertSame(2, PritomnostAbsence::where('cesty_id', $trip->id)->count());
        Mail::assertNotSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->viewTemplate === self::APPROVAL_REQUEST_TEMPLATE);
    }

    public function test_a_failed_move_of_the_absences_keeps_the_new_dates_and_says_so(): void
    {
        $trip = $this->tripOfSomebodyKnownToPritomnost();
        $this->confirm($trip);
        $this->failWritesTo('dochadzka', 'absence');

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip->fresh()), TripForm::reportFor($trip, [
            'datetime_start' => '2026-03-11T09:00',
            'datetime_end' => '2026-03-13T16:00',
        ]));

        $response->assertRedirect(route('trip.edit', $trip))
            ->assertSessionHas('message', 'Doplnenú cestu sa nepodarilo zosynchronizovať s dochádzkovým systémom.');
        $this->assertSame('2026-03-11 09:00', $trip->fresh()->datetime_start->format('Y-m-d H:i'));
    }

    public function test_when_the_new_absences_cannot_be_written_the_old_ones_stay(): void
    {
        $trip = $this->tripOfSomebodyKnownToPritomnost();
        $this->confirm($trip);
        $idsBefore = PritomnostAbsence::orderBy('id')->pluck('id')->all();
        PritomnostAbsence::creating(fn () => throw new RuntimeException('Writing the new absence is refused in this test.'));

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip->fresh()), TripForm::reportFor($trip, [
            'datetime_start' => '2026-03-11T09:00',
            'datetime_end' => '2026-03-13T16:00',
        ]));

        $response->assertSessionHas('message', 'Doplnenú cestu sa nepodarilo zosynchronizovať s dochádzkovým systémom.');
        $this->assertCount(2, $idsBefore);
        $this->assertSame($idsBefore, PritomnostAbsence::orderBy('id')->pluck('id')->all());
    }

    public function test_a_failed_removal_of_the_absences_still_cancels_the_trip_and_says_so(): void
    {
        $trip = $this->tripOfSomebodyKnownToPritomnost();
        $this->confirm($trip);
        $this->failWritesTo('dochadzka', 'absence');

        $response = $this->actingAs($this->secretariat)->put(route('trip.cancel', $trip));

        $response->assertRedirect(route('trip.edit', $trip))
            ->assertSessionHas('message', 'Stornovanú cestu sa nepodarilo odstrániť z dochádzkového systému.');
        $this->assertSame(TripState::CANCELLED, $trip->fresh()->state);
        $this->assertSame(2, PritomnostAbsence::where('cesty_id', $trip->id)->count());
    }

    public function test_a_failed_write_of_a_new_trip_stores_nothing_and_says_so(): void
    {
        $traveller = User::factory()->employee()->create();
        $this->failWritesTo(DB::getDefaultConnection(), 'business_trips');

        $response = $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller));

        $response->assertRedirect(route('homepage'))
            ->assertSessionHas('message', 'Pracovná cesta nebola kvôli chybe vytvorená. Zopakujte to neskôr, prosím.');
        $this->assertSame(0, BusinessTrip::count());
        Mail::assertNothingSent();
    }

    public function test_a_failed_new_trip_leaves_no_attachment_on_the_disk(): void
    {
        Storage::fake('uploads');
        $traveller = User::factory()->employee()->create();
        $this->failWritesTo(DB::getDefaultConnection(), 'countries');

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'upload_name' => UploadedFile::fake()->create('pozvanka.pdf', 20, 'application/pdf'),
        ]));

        $this->assertSame(0, BusinessTrip::count());
        $this->assertSame([], Storage::disk('uploads')->allFiles());
    }

    public function test_a_failed_write_of_a_report_keeps_the_trip_as_it_was_and_says_so(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();
        $this->failWritesTo(DB::getDefaultConnection(), 'business_trips');

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip));

        $response->assertSessionHas('message', 'Údaje o ceste neboli kvôli chybe aktualizované. Skúste to neskôr, prosím.');
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
        Mail::assertNothingSent();
    }

    /** Every insert, update or delete of the table on that connection fails from now on, as when the database refuses it. */
    private function failWritesTo(string $connection, string $table): void
    {
        DB::connection($connection)->beforeExecuting(function (string $query) use ($table) {
            if (preg_match('/^\s*(insert|update|delete)\b.*`'.preg_quote($table, '/').'`/is', $query)) {
                throw new RuntimeException("Writing to {$table} is refused in this test.");
            }
        });
    }

    private function tripOfSomebodyKnownToPritomnost(): BusinessTrip
    {
        $traveller = User::factory()->employee()->create();
        PritomnostUser::factory()->matching($traveller)->create();

        return BusinessTrip::factory()->for($traveller)
            ->between(Carbon::parse('2026-03-10 08:00'), Carbon::parse('2026-03-11 18:00'))->create();
    }

    private function confirm(BusinessTrip $trip): TestResponse
    {
        return $this->actingAs($this->secretariat)->put(route('trip.confirm', $trip), ['sofia_id' => self::IDENTIFIER]);
    }
}
