<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Enums\TripType;
use App\Models\BusinessTrip;
use App\Models\Contribution;
use App\Models\Country;
use App\Models\SppSymbol;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * Creating a trip through the "new trip" form: what is stored, what is refused, what the traveller is told.
 */
class TripCreationTest extends DatabaseTestCase
{
    private const LATE_WARNING_FRAGMENT = 'nie je to v súlade s pravidlami';

    /** The warning as rendered with the default notice periods (4 and 11 working days), whitespace included. */
    private const DEFAULT_LATE_WARNING = 'Vaša pracovná cesta bude pridaná, ale nie je to v súlade s pravidlami.
                               Cestu vždy pridávajte minimálne 4 pracovné dni pred jej začiatkom v prípade,
                               že ide o tuzemskú cestu, a 11 pracovných dní pred začiatkom v prípade zahraničnej cesty.';

    public function test_a_new_trip_is_stored_with_what_the_form_says(): void
    {
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'place' => 'Košice',
            'purpose_details' => 'Seminár',
            'event_url' => 'https://example.com/seminar',
        ]));

        $response->assertRedirect(route('homepage'));
        $trip = BusinessTrip::sole();
        $this->assertSame(TripState::NEW, $trip->state);
        $this->assertSame(TripType::DOMESTIC, $trip->type);
        $this->assertSame(['Košice', 'Seminár', 'https://example.com/seminar'], [$trip->place, $trip->purpose_details, $trip->event_url]);
    }

    public function test_a_trip_abroad_is_foreign(): void
    {
        $traveller = User::factory()->employee()->create();
        $abroad = Country::where('name', '!=', 'Slovensko')->firstOrFail();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, ['country_id' => $abroad->id]));

        $this->assertSame(TripType::FOREIGN, BusinessTrip::sole()->type);
    }

    public function test_the_form_completes_what_the_profile_lacks_and_changes_nothing_else(): void
    {
        $traveller = User::factory()->extern()->create(['first_name' => 'Eva', 'department' => 'KAI', 'address' => null, 'iban' => null]);

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'first_name' => 'Jana', 'department' => 'KI', 'address' => 'Mlynská dolina 1',
        ]))->assertSessionHasNoErrors();

        $traveller->refresh();
        $this->assertSame(['Eva', 'KAI', 'Mlynská dolina 1'], [$traveller->first_name, $traveller->department, $traveller->address]);
        $this->assertSame(TripForm::filledInFor($traveller)['iban'], $traveller->iban);
    }

    // Production 16. 11. 2026: a start typed as 0206-11-30 made a trip of 1800 years whose page could not be shown.
    public function test_a_start_with_a_mistyped_year_is_refused(): void
    {
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'datetime_start' => '0206-11-30T07:00',
            'datetime_end' => '2026-12-04T23:59',
        ]));

        $response->assertSessionHasErrors(['datetime_start' => 'Skontrolujte rok začiatku cesty.']);
        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_a_new_trip_may_start_up_to_a_year_back_and_up_to_two_years_ahead(): void
    {
        $traveller = User::factory()->employee()->create();
        $tooEarly = now()->subYear()->subDay();
        $tooLate = now()->addYears(2)->addDay();

        foreach ([$tooEarly, $tooLate] as $start) {
            $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
                'datetime_start' => $start->format(TripForm::DATETIME_LOCAL_FORMAT),
                'datetime_end' => $start->copy()->addDays(2)->format(TripForm::DATETIME_LOCAL_FORMAT),
            ]))->assertSessionHasErrors('datetime_start');
        }
        $this->assertSame(0, BusinessTrip::count());

        $lastYear = now()->subYear()->addDay();
        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'datetime_start' => $lastYear->format(TripForm::DATETIME_LOCAL_FORMAT),
            'datetime_end' => $lastYear->copy()->addDays(2)->format(TripForm::DATETIME_LOCAL_FORMAT),
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, BusinessTrip::count());
    }

    public function test_a_trip_longer_than_a_year_is_refused(): void
    {
        $traveller = User::factory()->employee()->create();
        $start = now()->addMonth()->setTime(8, 0);

        $response = $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'datetime_start' => $start->format(TripForm::DATETIME_LOCAL_FORMAT),
            'datetime_end' => $start->copy()->addYear()->addDay()->format(TripForm::DATETIME_LOCAL_FORMAT),
        ]));

        $response->assertSessionHasErrors(['datetime_end' => 'Cesta môže trvať najviac jeden rok. Skontrolujte rok začiatku a konca.']);
        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_the_same_trip_cannot_be_submitted_twice(): void
    {
        $traveller = User::factory()->employee()->create();
        $form = TripForm::filledInFor($traveller);
        $this->actingAs($traveller)->post(route('trip.store'), $form);

        $response = $this->actingAs($traveller)->post(route('trip.store'), $form);

        $response->assertSessionHasErrors('duplicate');
        $this->assertSame(1, BusinessTrip::count());
    }

    public function test_a_cancelled_trip_does_not_block_submitting_it_again(): void
    {
        $traveller = User::factory()->employee()->create();
        $form = TripForm::filledInFor($traveller);
        $this->actingAs($traveller)->post(route('trip.store'), $form);
        BusinessTrip::sole()->update(['state' => TripState::CANCELLED]);

        $this->actingAs($traveller)->post(route('trip.store'), $form);

        $this->assertSame(2, BusinessTrip::count());
    }

    // The deadline check counts working days from the real clock (new DateTime() in store), not from the
    // application's clock, so these tests use distances that hold on any weekday: tomorrow is always too late,
    // a month ahead is always in time.

    public function test_a_domestic_trip_less_than_four_working_days_ahead_is_stored_with_a_warning(): void
    {
        $response = $this->submitTripStartingIn(1, 'Slovensko');

        $response->assertSessionHas('warning', fn (?string $warning) => str_contains((string) $warning, self::LATE_WARNING_FRAGMENT));
        $response->assertSessionHas('warning', self::DEFAULT_LATE_WARNING);
        $this->assertSame(1, BusinessTrip::count());
    }

    public function test_a_domestic_trip_submitted_in_time_gets_no_warning(): void
    {
        $response = $this->submitTripStartingIn(30, 'Slovensko');

        $this->assertNull(session('warning'));
        $response->assertSessionHas('message');
    }

    public function test_a_trip_eight_days_ahead_is_late_abroad_but_in_time_at_home(): void
    {
        $abroad = Country::where('name', '!=', 'Slovensko')->firstOrFail()->name;

        // eight calendar days hold at least four working days, but never eleven
        $this->submitTripStartingIn(8, $abroad)
            ->assertSessionHas('warning', fn (?string $warning) => str_contains((string) $warning, self::LATE_WARNING_FRAGMENT));
        $this->submitTripStartingIn(8, 'Slovensko')->assertSessionHas('message');
        $this->assertNull(session('warning'));
    }

    public function test_a_foreign_trip_a_month_ahead_gets_no_warning(): void
    {
        $abroad = Country::where('name', '!=', 'Slovensko')->firstOrFail()->name;

        $this->submitTripStartingIn(30, $abroad)->assertSessionHas('message');
        $this->assertNull(session('warning'));
    }

    public function test_the_end_must_come_after_the_start(): void
    {
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'datetime_start' => '2026-12-10T10:00', 'datetime_end' => '2026-12-10T09:00',
        ]));

        $response->assertSessionHasErrors('datetime_end');
        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_an_spp_symbol_is_required(): void
    {
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, ['spp_symbol_id' => '']));

        $response->assertSessionHasErrors('spp_symbol_id');
        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_a_prepaid_conference_fee_is_stored_with_the_trip(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'conference_fee' => 'on',
            'organiser_name' => 'ACM',
            'organiser_address' => '1601 Broadway, New York',
            'organiser_iban' => 'SK3112000000198742637541',
            'amount' => 'EUR 350',
        ]));

        $fee = BusinessTrip::sole()->conferenceFee;
        $this->assertSame(['ACM', 'SK3112000000198742637541', '350'], [$fee->organiser_name, $fee->iban, $fee->amount], 'an amount in euros is kept in one form since QA 13. 12.');
    }

    public function test_a_conference_fee_needs_the_organiser(): void
    {
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, ['conference_fee' => 'on']));

        $response->assertSessionHasErrors(['organiser_name', 'organiser_address', 'organiser_iban', 'amount']);
        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_a_reimbursement_is_stored_with_the_trip(): void
    {
        $traveller = User::factory()->employee()->create();
        $spp = SppSymbol::factory()->active()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'reimbursement' => 'on', 'reimbursement_spp_symbol_id' => $spp->id, 'reimbursement_date' => '2026-12-31',
        ]));

        $reimbursement = BusinessTrip::sole()->reimbursement;
        $this->assertSame($spp->id, $reimbursement->spp_symbol_id);
        $this->assertSame('2026-12-31', Carbon::parse($reimbursement->reimbursement_date)->toDateString());
    }

    public function test_an_external_traveller_states_the_contribution_of_the_trip(): void
    {
        $extern = User::factory()->extern()->create();
        $research = Contribution::firstOrFail();

        $this->actingAs($extern)->post(route('trip.store'), TripForm::filledInFor($extern, [
            'address' => 'Mlynská dolina 1',
            'contribution_'.$research->id => 'on',
            'contribution_'.$research->id.'_detail' => 'Spoločný článok',
        ]));

        $contribution = BusinessTrip::sole()->contributions->sole();
        $this->assertTrue($contribution->is($research));
        $this->assertSame('Spoločný článok', $contribution->pivot->detail);
    }

    public function test_an_external_traveller_must_give_an_address(): void
    {
        $extern = User::factory()->extern()->create(['address' => null]);

        $response = $this->actingAs($extern)->post(route('trip.store'), TripForm::filledInFor($extern, ['address' => '']));

        $response->assertSessionHasErrors('address');
    }

    public function test_contributions_of_an_employee_are_ignored(): void
    {
        $employee = User::factory()->employee()->create();
        $research = Contribution::firstOrFail();

        $this->actingAs($employee)->post(route('trip.store'), TripForm::filledInFor($employee, [
            'contribution_'.$research->id => 'on',
        ]));

        $this->assertCount(0, BusinessTrip::sole()->contributions);
    }

    public function test_the_attachment_is_stored_and_can_be_downloaded_by_the_traveller_and_the_secretariat(): void
    {
        Storage::fake('uploads');
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'upload_name' => UploadedFile::fake()->create('pozvanka.pdf', 20, 'application/pdf'),
        ]));

        $trip = BusinessTrip::sole();
        Storage::disk('uploads')->assertExists($trip->upload_name);
        $this->actingAs($traveller)->get(route('trip.attachment', $trip))->assertOk();
        $this->actingAs(User::factory()->secretariat()->create())->get(route('trip.attachment', $trip))->assertOk();
    }

    public function test_a_trip_without_attachment_has_nothing_to_download(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->get(route('trip.attachment', $trip))->assertNotFound();
    }

    public function test_the_secretariat_creates_a_trip_on_behalf_of_a_traveller_and_completes_their_profile(): void
    {
        $traveller = User::factory()->employee()->create(['department' => '']);
        $secretariat = User::factory()->secretariat()->create(['department' => 'KAI']);

        $this->actingAs($secretariat)->post(route('trip.store'), TripForm::filledInOnBehalfOf($traveller, ['department' => 'KAG']));

        $this->assertTrue(BusinessTrip::sole()->user->is($traveller));
        $this->assertSame('KAG', $traveller->fresh()->department);
        $this->assertNotSame('KAG', $secretariat->fresh()->department);
    }

    public function test_an_unknown_traveller_is_reported_back(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($secretariat)->post(route('trip.store'), TripForm::filledInFor($traveller, ['target_user' => 999999]));

        $response->assertSessionHasErrors();
        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_the_form_opens_for_the_secretariat_with_a_chosen_traveller(): void
    {
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs(User::factory()->secretariat()->create())->get(route('trip.create', ['user' => $traveller->id]));

        $response->assertOk();
        $this->assertTrue($response->viewData('user')->is($traveller));
    }

    public function test_a_traveller_cannot_open_the_form_for_somebody_else(): void
    {
        $traveller = User::factory()->employee()->create();
        $colleague = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)->get(route('trip.create', ['user' => $colleague->id]));

        $response->assertOk();
        $this->assertTrue($response->viewData('user')->is($traveller));
    }

    private function submitTripStartingIn(int $days, string $countryName): TestResponse
    {
        $traveller = User::factory()->employee()->create();
        $startAt = Carbon::now()->addDays($days)->setTime(8, 0);

        return $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'country_id' => Country::getIdOf($countryName),
            'datetime_start' => $startAt->format(TripForm::DATETIME_LOCAL_FORMAT),
            'datetime_end' => $startAt->copy()->addDays(2)->format(TripForm::DATETIME_LOCAL_FORMAT),
        ]));
    }
}
