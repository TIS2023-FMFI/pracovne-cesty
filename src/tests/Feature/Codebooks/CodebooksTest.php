<?php

namespace Tests\Feature\Codebooks;

use App\Enums\Codebook;
use App\Enums\DocumentType;
use App\Mail\SimpleMail;
use App\Models\AuditEntry;
use App\Models\BusinessTrip;
use App\Models\Country;
use App\Models\TripPurpose;
use App\Models\User;
use App\Support\Deadlines;
use App\Support\SlovakDays;
use App\ViewModels\TripFormOptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;
use Tests\Support\PdfText;
use Tests\Support\PrintsDocuments;

/** The secretariat keeps the choices of the trip form and the deadlines (2B.5, O25). */
class CodebooksTest extends DatabaseTestCase
{
    use PrintsDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->secretariat()->create());
    }

    /** @return iterable<string, array{Codebook}> */
    public static function codebooks(): iterable
    {
        foreach (Codebook::cases() as $codebook) {
            yield $codebook->value => [$codebook];
        }
    }

    #[DataProvider('codebooks')]
    public function test_an_added_item_is_offered_at_once_and_recorded(Codebook $codebook): void
    {
        $this->add($codebook, 'Nová položka')->assertSessionHasNoErrors();

        $item = $codebook->items()->where('name', 'Nová položka')->sole();
        $this->assertTrue($this->offersToTraveller('Nová položka'));
        $this->assertSame(1, AuditEntry::whereMorphedTo('auditable', $item)->count());
        $this->get(route('codebooks.index'))->assertOk()->assertSee('Nová položka');
    }

    #[DataProvider('codebooks')]
    public function test_an_item_already_in_the_list_is_refused(Codebook $codebook): void
    {
        $taken = $codebook->items()->orderByDesc('id')->firstOrFail();

        $this->add($codebook, $taken->name)->assertSessionHasErrorsIn($codebook->value.'-new', 'name');
        $this->save($codebook, $taken->id, $taken->name, true)->assertSessionHasNoErrors();
    }

    public function test_a_hidden_item_stays_in_the_trips_that_have_it_and_for_the_secretariat(): void
    {
        $purpose = TripPurpose::where('name', 'konferencia')->sole();
        $trip = BusinessTrip::factory()->create(['trip_purpose_id' => $purpose->id]);
        $another = BusinessTrip::factory()->create(['trip_purpose_id' => TripPurpose::whereKeyNot($purpose->id)->value('id')]);

        $this->save(Codebook::PURPOSES, $purpose->id, 'konferencia', false);

        $this->assertFalse($this->offersToTraveller('konferencia'));
        $this->assertContains('konferencia', TripFormOptions::forTripSeenBy($trip, $trip->user)->purposes);
        $this->assertNotContains('konferencia', TripFormOptions::forTripSeenBy($another, $another->user)->purposes);
        $this->assertContains('konferencia', TripFormOptions::forTripSeenBy($another, User::factory()->secretariat()->create())->purposes);
    }

    public function test_slovakia_can_be_neither_renamed_nor_hidden(): void
    {
        $this->save(Codebook::COUNTRIES, Country::getIdOf(Country::HOME), 'SR', false)->assertForbidden();

        $this->assertTrue(Country::where('name', Country::HOME)->sole()->user_visible);
    }

    public function test_an_unknown_list_or_item_is_not_found(): void
    {
        $this->post('/codebooks/users', ['name' => 'x'])->assertNotFound();
        $this->save(Codebook::TRANSPORTS, 999999, 'x', true)->assertNotFound();
    }

    public function test_a_trip_does_not_count_as_a_change_of_its_country(): void
    {
        $country = Country::where('name', 'Rakúsko')->sole();

        $country->incrementTripsCount();

        $this->assertSame(0, AuditEntry::whereMorphedTo('auditable', $country)->count());
    }

    public function test_stored_deadlines_apply_everywhere(): void
    {
        $this->saveDeadlines([Deadlines::REPORT_DUE => 6, Deadlines::REMINDER => 5])->assertSessionHasNoErrors();

        $this->assertSame(6, Deadlines::reportDueDays());
        $trip = BusinessTrip::factory()->confirmed()->between(now()->subDays(8), now()->subDays(5))->create();
        Mail::fake();
        $this->artisan('trip-reports:send-deadline-reminders');
        Mail::assertSent(SimpleMail::class, static fn (SimpleMail $mail) => $mail->hasTo($trip->user->email)
            && str_contains($mail->messageText, 'že o 1 deň, '));
    }

    public function test_a_reminder_after_the_deadline_is_refused(): void
    {
        $this->saveDeadlines([Deadlines::REPORT_DUE => 7, Deadlines::REMINDER => 7])->assertSessionHasErrors(Deadlines::REMINDER);
        $this->saveDeadlines([Deadlines::REPORT_DUE => 'x', Deadlines::REMINDER => 3])->assertSessionHasErrors(Deadlines::REPORT_DUE);

        $this->assertSame(10, Deadlines::reportDueDays());
    }

    public function test_the_agreement_prints_the_stored_deadline(): void
    {
        if (! is_executable(config('laratex.binPath')) || ! PdfText::isAvailable()) {
            $this->markTestSkipped('Needs pdflatex and pdftotext.');
        }
        $this->saveDeadlines([Deadlines::REPORT_DUE => 15]);
        $trip = BusinessTrip::factory()->for(User::factory()->extern())->confirmed()->create();

        $this->assertStringContainsString('povinný do 15 dní od', PdfText::of($this->printed($trip, DocumentType::COMPENSATION_AGREEMENT)));
    }

    public function test_days_are_counted_in_slovak(): void
    {
        $this->assertSame(['1 deň', '2 dni', '4 dni', '5 dní', '22 dní', '0 dní'], array_map(SlovakDays::count(...), [1, 2, 4, 5, 22, 0]));
        $this->assertSame(['1 dňa', '3 dní'], array_map(SlovakDays::within(...), [1, 3]));
        $this->assertSame(['1 pracovný deň', '4 pracovné dni', '11 pracovných dní'], array_map(SlovakDays::workingCount(...), [1, 4, 11]));
    }

    private function offersToTraveller(string $name): bool
    {
        $options = TripFormOptions::forNewTrip(User::factory()->employee()->create());

        return $options->transports->concat($options->purposes)->concat($options->countries)->contains($name);
    }

    private function add(Codebook $codebook, string $name): TestResponse
    {
        return $this->post(route('codebooks.store', $codebook), ['name' => $name, 'user_visible' => '1']);
    }

    private function save(Codebook $codebook, int $id, string $name, bool $visible): TestResponse
    {
        return $this->put(route('codebooks.update', [$codebook, $id]), ['name' => $name] + ($visible ? ['user_visible' => '1'] : []));
    }

    private function saveDeadlines(array $changes): TestResponse
    {
        return $this->put(route('codebooks.deadlines'), $changes + Deadlines::all());
    }
}
