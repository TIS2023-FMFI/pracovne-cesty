<?php

namespace Tests\Feature\Trips;

use App\Enums\ReceiptKind;
use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\ExpenseReceipt;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * The invoice for a conference fee paid in advance (task 1.8.3, O49): optional, several files, the same kinds
 * of files as receipts; uploaded with the new trip or later, by the traveller or the secretariat, until the
 * trip is closed.
 */
class ConferenceFeeInvoiceTest extends DatabaseTestCase
{
    private const FEE = ['conference_fee' => 'on', 'organiser_name' => 'ACM', 'organiser_address' => 'Adresa 1',
        'organiser_iban' => 'SK3112000000198742637541', 'amount' => '350'];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('uploads');
    }

    public function test_the_invoice_can_come_with_the_new_trip(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, self::FEE + [
            'fee_invoices' => [$this->pdf('faktura.pdf')],
        ]))->assertSessionHasNoErrors();

        $invoice = ExpenseReceipt::sole();
        $this->assertSame(ReceiptKind::FEE_INVOICE, $invoice->kind);
        $this->assertSame('faktura.pdf', $invoice->original_name);
        Storage::disk('uploads')->assertExists($invoice->stored_path);
    }

    public function test_the_invoice_is_optional(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, self::FEE))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, BusinessTrip::count());
        $this->assertSame(0, ExpenseReceipt::count());
    }

    public function test_the_traveller_adds_the_invoice_before_the_trip(): void
    {
        $trip = $this->tripWithFee(TripState::NEW);

        $this->upload($trip, $trip->user)->assertCreated()->assertJsonPath('receipts.0.name', 'faktura.pdf');
    }

    public function test_the_secretariat_adds_the_invoice_to_a_reported_trip(): void
    {
        $trip = $this->tripWithFee(TripState::COMPLETED);

        $this->upload($trip, User::factory()->secretariat()->create())->assertCreated();
    }

    public function test_no_invoice_without_a_conference_fee(): void
    {
        $trip = BusinessTrip::factory()->create(['state' => TripState::NEW, 'conference_fee_id' => null]);

        $this->upload($trip, $trip->user)->assertForbidden();
        $this->assertSame(0, ExpenseReceipt::count());
    }

    public function test_no_invoice_once_the_trip_is_closed(): void
    {
        $trip = $this->tripWithFee(TripState::CLOSED);

        $this->upload($trip, $trip->user)->assertForbidden();
        $this->upload($trip, User::factory()->secretariat()->create())->assertForbidden();
    }

    public function test_the_traveller_removes_a_wrong_invoice(): void
    {
        $trip = $this->tripWithFee(TripState::CONFIRMED);
        $this->upload($trip, $trip->user)->assertCreated();
        $invoice = ExpenseReceipt::sole();

        $this->actingAs($trip->user)->deleteJson(route('trip.receipt.delete', [$trip, $invoice]))->assertNoContent();

        $this->assertSame(0, ExpenseReceipt::count());
    }

    public function test_the_trip_page_offers_the_invoice_next_to_the_conference_fee(): void
    {
        $trip = $this->tripWithFee(TripState::NEW);

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))
            ->assertOk()
            ->assertSee('data-kind="'.ReceiptKind::FEE_INVOICE->value.'"', false);
    }

    public function test_removing_the_fee_removes_its_invoices(): void
    {
        $trip = $this->tripWithFee(TripState::NEW);
        $this->upload($trip, $trip->user)->assertCreated();
        $invoice = ExpenseReceipt::sole();

        $this->actingAs(User::factory()->secretariat()->create())
            ->put(route('trip.update', $trip), $this->editFormWithoutFee($trip))
            ->assertSessionHasNoErrors();

        $this->assertNull($trip->fresh()->conference_fee_id);
        $this->assertSame(0, ExpenseReceipt::count());
        Storage::disk('uploads')->assertMissing($invoice->stored_path);
    }

    public function test_an_invoice_with_a_name_too_long_to_keep_is_refused_with_the_new_trip(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, self::FEE + [
            'fee_invoices' => [$this->pdf(str_repeat('f', 252).'.pdf')],
        ]))->assertSessionHasErrors('fee_invoices.0');

        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_invoices_are_ignored_when_no_fee_is_requested(): void
    {
        $traveller = User::factory()->employee()->create();
        $notAllowed = UploadedFile::fake()->create('program.exe', 5);

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'fee_invoices' => [$notAllowed],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(1, BusinessTrip::count());
        $this->assertSame(0, ExpenseReceipt::count());
    }

    // ----------------------------------------------------------------------------------------------

    /** The trip form as the secretariat sends it, with the conference fee box left unchecked. */
    private function editFormWithoutFee(BusinessTrip $trip): array
    {
        return TripForm::filledInFor($trip->user, [
            'country_id' => $trip->country_id,
            'place' => $trip->place,
            'datetime_start' => $trip->datetime_start->format(TripForm::DATETIME_LOCAL_FORMAT),
            'datetime_end' => $trip->datetime_end->format(TripForm::DATETIME_LOCAL_FORMAT),
            'transport_id' => $trip->transport_id,
            'trip_purpose_id' => $trip->trip_purpose_id,
            'spp_symbol_id' => $trip->spp_symbol_id,
            'sofia_id' => $trip->sofia_id,
        ]);
    }

    private function tripWithFee(TripState $state): BusinessTrip
    {
        return BusinessTrip::factory()->create(['state' => $state, 'conference_fee_id' => ConferenceFee::factory()]);
    }

    private function upload(BusinessTrip $trip, User $user): TestResponse
    {
        return $this->actingAs($user)->postJson(route('trip.receipts.store', $trip), [
            'kind' => ReceiptKind::FEE_INVOICE->value, 'files' => [$this->pdf('faktura.pdf')],
        ]);
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }
}
