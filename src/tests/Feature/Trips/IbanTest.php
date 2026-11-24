<?php

namespace Tests\Feature\Trips;

use App\Enums\DocumentType;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\User;
use App\Rules\ValidIban;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\DatabaseTestCase;
use Tests\Support\PdfText;
use Tests\Support\XlsxText;
use Tests\Support\TripForm;

/**
 * An account number is kept, shown and printed without spaces (it is copied into SOFIA as it is) and a typo
 * in it is caught by its check digits.
 */
class IbanTest extends DatabaseTestCase
{
    private const TYPED = 'sk31 1200 0000 1987 4263 7541';

    private const STORED = 'SK3112000000198742637541';

    private const MISTYPED = 'SK31 1200 0000 1987 4263 7542';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_a_new_trip_and_the_profile_keep_the_account_without_spaces(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)
            ->post(route('trip.store'), TripForm::filledInFor($traveller, ['iban' => self::TYPED, 'storeIban' => 'on']))
            ->assertSessionHasNoErrors();

        $this->assertSame(self::STORED, DB::table('business_trips')->value('iban'));
        $this->assertSame(self::STORED, DB::table('users')->where('id', $traveller->id)->value('iban'));
    }

    public function test_a_mistyped_account_is_refused_with_a_hint(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)
            ->post(route('trip.store'), TripForm::filledInFor($traveller, ['iban' => self::MISTYPED]))
            ->assertSessionHasErrors(['iban' => ValidIban::MESSAGE]);

        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_the_organiser_account_is_kept_without_spaces_and_checked(): void
    {
        $traveller = User::factory()->employee()->create();
        $fee = ['conference_fee' => 'on', 'organiser_name' => 'ACM', 'organiser_address' => 'Adresa 1', 'amount' => 'EUR 350'];

        $this->actingAs($traveller)
            ->post(route('trip.store'), TripForm::filledInFor($traveller, $fee + ['organiser_iban' => self::MISTYPED]))
            ->assertSessionHasErrors(['organiser_iban' => ValidIban::MESSAGE]);

        $this->actingAs($traveller)
            ->post(route('trip.store'), TripForm::filledInFor($traveller, $fee + ['organiser_iban' => self::TYPED]))
            ->assertSessionHasNoErrors();
        $this->assertSame(self::STORED, DB::table('conference_fees')->value('iban'));
    }

    public function test_an_organiser_from_a_country_without_iban_keeps_its_own_account_number(): void
    {
        $traveller = User::factory()->employee()->create();
        $fee = ['conference_fee' => 'on', 'organiser_name' => 'ACM', 'organiser_address' => 'New York', 'amount' => 'USD 350'];

        $this->actingAs($traveller)
            ->post(route('trip.store'), TripForm::filledInFor($traveller, $fee + ['organiser_iban' => '026009593 1234567']))
            ->assertSessionHasNoErrors();

        $this->assertSame('0260095931234567', DB::table('conference_fees')->value('iban'));
    }

    public function test_editing_a_trip_refuses_a_mistyped_account(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)
            ->put(route('trip.update', $trip), TripForm::filledInFor($trip->user, ['iban' => self::MISTYPED]))
            ->assertSessionHasErrors(['iban' => ValidIban::MESSAGE]);
    }

    public function test_an_account_stored_earlier_with_spaces_is_shown_without_them_and_kept_until_saved(): void
    {
        $trip = BusinessTrip::factory()->create();
        DB::table('business_trips')->where('id', $trip->id)->update(['iban' => self::TYPED]);

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))
            ->assertOk()
            ->assertSee('value="' . self::STORED . '"', false);

        $this->assertSame(self::TYPED, DB::table('business_trips')->where('id', $trip->id)->value('iban'));
    }

    public function test_documents_print_the_account_without_spaces(): void
    {
        if (! is_executable(config('laratex.binPath'))) {
            $this->markTestSkipped('pdflatex is not installed at '.config('laratex.binPath'));
        }
        $trip = BusinessTrip::factory()->completed()->create();
        DB::table('business_trips')->where('id', $trip->id)->update(['iban' => self::TYPED]);
        $fee = ConferenceFee::factory()->create();
        DB::table('conference_fees')->where('id', $fee->id)->update(['iban' => self::TYPED]);
        $prepaid = BusinessTrip::factory()->confirmed()->create(['conference_fee_id' => $fee->id]);

        $report = $this->actingAs($trip->user)
            ->get(route('trip.export', ['trip' => $trip, 'fileType' => DocumentType::DOMESTIC_REPORT->value]));
        $order = $this->actingAs($prepaid->user)
            ->get(route('trip.export', ['trip' => $prepaid, 'fileType' => DocumentType::PAYMENT_ORDER->value]));

        $this->assertStringContainsString(self::STORED, PdfText::of($report));
        $this->assertStringContainsString(self::STORED, XlsxText::of($order));
    }
}
