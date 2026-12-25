<?php

namespace Tests\Feature\Trips;

use App\Enums\ReceiptKind;
use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\ExpenseReceipt;
use App\Models\User;
use App\Rules\AllowedAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;
use ZipArchive;

/**
 * Receipts for the expenses of a trip (release 1.8, #214, O20): several files to each of travel, accommodation,
 * participation fee, insurance and other expenses; Word, Excel, PDF, pictures and OpenDocument.
 *
 * A receipt is uploaded as soon as it is chosen, on its own (Peter, 23. 11.): the traveller adds files one by
 * one and removes a wrong one while the report is not yet filed, and the state of the trip does not change.
 */
class ExpenseReceiptsTest extends DatabaseTestCase
{
    private BusinessTrip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('uploads');
        $this->trip = BusinessTrip::factory()->confirmed()->create();
    }

    public function test_receipts_chosen_one_by_one_add_up_and_the_trip_stays_confirmed(): void
    {
        $this->upload(ReceiptKind::TRAVELLING, [$this->pdf('listok-tam.pdf')])->assertCreated();
        $this->upload(ReceiptKind::TRAVELLING, [$this->pdf('listok-spat.pdf')])
            ->assertCreated()
            ->assertJsonCount(2, 'receipts')
            ->assertJsonPath('receipts.1.name', 'listok-spat.pdf');
        $this->upload(ReceiptKind::OTHER, [UploadedFile::fake()->create('parkovne.xlsx', 12)])->assertCreated();

        $receipts = $this->trip->receipts()->get();
        $this->assertCount(3, $receipts);
        $this->assertSame($this->trip->user_id, $receipts->first()->uploaded_by);
        $receipts->each(fn (ExpenseReceipt $receipt) => Storage::disk('uploads')->assertExists($receipt->stored_path));
        $this->assertSame(TripState::CONFIRMED, $this->trip->fresh()->state);
    }

    public function test_several_receipts_can_be_chosen_at_once(): void
    {
        $this->upload(ReceiptKind::ACCOMMODATION, [$this->pdf('hotel-1.pdf'), $this->pdf('hotel-2.pdf')])
            ->assertCreated()
            ->assertJsonCount(2, 'receipts');
    }

    /** The nightly backup runs as another user of the web server's group (26. 12.: it could not open the folders). */
    public function test_the_folders_of_receipts_can_be_read_by_the_group_but_not_by_others(): void
    {
        Storage::fake('uploads', config('filesystems.disks.uploads'));

        $this->upload(ReceiptKind::TRAVELLING, [$this->pdf('listok.pdf')])->assertCreated();

        foreach (['receipts', 'receipts/'.$this->trip->id] as $folder) {
            $permissions = fileperms(Storage::disk('uploads')->path($folder));
            $this->assertSame(0050, $permissions & 0057, sprintf('%s has %o', $folder, $permissions & 0777));
        }
    }

    public function test_the_advance_takes_no_receipts(): void
    {
        $this->actingAs($this->trip->user)
            ->postJson(route('trip.receipts.store', $this->trip), ['kind' => 'advance', 'files' => [$this->pdf('zaloha.pdf')]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('kind');

        $this->assertSame(0, ExpenseReceipt::count());
    }

    public function test_a_program_is_not_accepted_as_a_receipt(): void
    {
        // A real file: a fake one reports the content type of its name, not of its content
        $path = tempnam(sys_get_temp_dir(), 'receipt');
        file_put_contents($path, '<?php echo "hi"; ?>');

        $this->upload(ReceiptKind::OTHER, [new UploadedFile($path, 'blocek.pdf', null, UPLOAD_ERR_OK, true)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('files.0');
    }

    public function test_a_receipt_over_the_size_limit_or_of_another_type_is_refused(): void
    {
        $this->upload(ReceiptKind::OTHER, [UploadedFile::fake()->create('velky.pdf', 10241)])->assertJsonValidationErrors('files.0');
        $this->upload(ReceiptKind::OTHER, [UploadedFile::fake()->create('program.exe', 5)])->assertJsonValidationErrors('files.0');

        $this->assertSame(0, ExpenseReceipt::count());
    }

    public function test_word_excel_and_opendocument_receipts_are_accepted_for_any_expense(): void
    {
        $this->upload(ReceiptKind::ACCOMMODATION, [UploadedFile::fake()->create('hotel.docx', 5)])->assertCreated();
        $this->upload(ReceiptKind::PARTICIPATION, [UploadedFile::fake()->create('faktura.ods', 5)])->assertCreated();
        $this->upload(ReceiptKind::INSURANCE, [UploadedFile::fake()->create('poistka.xls', 5)])->assertCreated();

        $this->assertSame(3, ExpenseReceipt::count());
    }

    public function test_at_most_ten_receipts_per_expense_also_over_several_uploads(): void
    {
        foreach (range(1, 9) as $i) {
            $this->receiptOnTrip();
        }

        $this->upload(ReceiptKind::OTHER, [$this->pdf('10.pdf'), $this->pdf('11.pdf')])->assertJsonValidationErrors('files');
        $this->upload(ReceiptKind::OTHER, [$this->pdf('10.pdf')])->assertCreated();
    }

    public function test_an_upload_needs_a_file(): void
    {
        $this->upload(ReceiptKind::OTHER, [])->assertJsonValidationErrors('files');
    }

    public function test_a_file_name_too_long_to_keep_is_refused(): void
    {
        $this->upload(ReceiptKind::OTHER, [$this->pdf(str_repeat('a', 252).'.pdf')])->assertJsonValidationErrors('files.0');
    }

    public function test_receipts_appear_on_the_trip_page_with_their_expense(): void
    {
        $this->upload(ReceiptKind::ACCOMMODATION, [$this->pdf('hotel.pdf')]);
        $receipt = ExpenseReceipt::sole();

        $this->actingAs($this->trip->user)->get(route('trip.edit', $this->trip))
            ->assertSee('hotel.pdf')
            ->assertSee(route('trip.receipt', [$this->trip, $receipt]), false)
            ->assertSee(route('trip.receipts.store', $this->trip), false)
            ->assertSee(route('trip.receipts', $this->trip), false);
    }

    /** Like the attachment, a too large receipt is caught in the browser before it is sent (QA 13. 12.). */
    public function test_the_page_tells_the_browser_the_size_limit_of_a_receipt(): void
    {
        $this->actingAs($this->trip->user)->get(route('trip.edit', $this->trip))
            ->assertSee('data-max-bytes="'.(AllowedAttachment::MAX_KILOBYTES * 1024).'"', false)
            ->assertSee('data-too-large="Doklad môže mať najviac 10 MB."', false);
    }

    public function test_filing_the_report_keeps_the_uploaded_receipts(): void
    {
        $this->upload(ReceiptKind::OTHER, [$this->pdf('blocek.pdf')]);

        $this->actingAs($this->trip->user)->put(route('trip.update', $this->trip), TripForm::reportFor($this->trip))
            ->assertSessionHasNoErrors();

        $this->assertSame(TripState::COMPLETED, $this->trip->fresh()->state);
        $this->assertSame(1, ExpenseReceipt::count());
    }

    public function test_the_traveller_and_the_secretariat_download_a_receipt_but_nobody_else(): void
    {
        $this->upload(ReceiptKind::INSURANCE, [$this->pdf('poistka.pdf')]);
        $url = route('trip.receipt', [$this->trip, ExpenseReceipt::sole()]);

        $this->actingAs($this->trip->user)->get($url)->assertOk()->assertDownload('poistka.pdf');
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
        $this->actingAs(User::factory()->employee()->create())->get($url)->assertForbidden();
    }

    public function test_a_receipt_is_reached_only_through_its_own_trip(): void
    {
        $this->upload(ReceiptKind::INSURANCE, [$this->pdf('poistka.pdf')]);
        $foreignTrip = BusinessTrip::factory()->confirmed()->create(['user_id' => $this->trip->user_id]);

        $this->actingAs($this->trip->user)->get(route('trip.receipt', [$foreignTrip, ExpenseReceipt::sole()]))
            ->assertNotFound();
    }

    public function test_all_receipts_of_a_trip_download_as_one_zip_sorted_by_expense(): void
    {
        $this->upload(ReceiptKind::TRAVELLING, [$this->pdf('listok.pdf'), $this->pdf('listok.pdf')]);
        $this->upload(ReceiptKind::PARTICIPATION, [$this->pdf('faktura.pdf')]);

        $response = $this->actingAs(User::factory()->admin()->create())->get(route('trip.receipts', $this->trip))->assertOk();

        $this->assertSame(['Cestovné/listok (2).pdf', 'Cestovné/listok.pdf', 'Vložné/faktura.pdf'], $this->zipEntries($response));
    }

    public function test_names_differing_only_in_capitals_do_not_overwrite_each_other_in_the_zip(): void
    {
        $this->upload(ReceiptKind::OTHER, [$this->pdf('Blocek.pdf'), $this->pdf('blocek.pdf')]);

        $entries = $this->zipEntries($this->actingAs($this->trip->user)->get(route('trip.receipts', $this->trip))->assertOk());

        $this->assertCount(2, array_unique(array_map('mb_strtolower', $entries)));
    }

    public function test_only_who_may_see_the_trip_downloads_the_zip(): void
    {
        $this->receiptOnTrip();

        $this->actingAs(User::factory()->employee()->create())->get(route('trip.receipts', $this->trip))->assertForbidden();
    }

    public function test_no_zip_when_no_receipt_file_is_left(): void
    {
        $receipt = $this->receiptOnTrip();
        Storage::disk('uploads')->delete($receipt->stored_path);

        $this->actingAs($this->trip->user)->get(route('trip.receipts', $this->trip))->assertNotFound();
    }

    public function test_the_traveller_removes_a_wrong_receipt_before_filing_the_report(): void
    {
        $receipt = $this->receiptOnTrip();

        $this->actingAs($this->trip->user)->deleteJson(route('trip.receipt.delete', [$this->trip, $receipt]))->assertNoContent();

        $this->assertModelMissing($receipt);
        Storage::disk('uploads')->assertMissing($receipt->stored_path);
        $this->assertSame(TripState::CONFIRMED, $this->trip->fresh()->state);
    }

    public function test_after_the_report_only_the_secretariat_changes_receipts_until_the_trip_is_closed(): void
    {
        $receipt = $this->receiptOnTrip();
        $this->trip->update(['state' => TripState::COMPLETED]);

        $this->upload(ReceiptKind::OTHER, [$this->pdf('neskoro.pdf')])->assertForbidden();
        $this->actingAs($this->trip->user)->deleteJson(route('trip.receipt.delete', [$this->trip, $receipt]))->assertForbidden();

        $secretariat = User::factory()->admin()->create();
        $this->actingAs($secretariat)->deleteJson(route('trip.receipt.delete', [$this->trip, $receipt]))->assertNoContent();
        $this->actingAs($secretariat)
            ->postJson(route('trip.receipts.store', $this->trip), ['kind' => 'other', 'files' => [$this->pdf('doplnene.pdf')]])
            ->assertCreated();
        $this->assertSame($secretariat->id, ExpenseReceipt::sole()->uploaded_by);

        $this->trip->update(['state' => TripState::CLOSED]);
        $this->actingAs($secretariat)->deleteJson(route('trip.receipt.delete', [$this->trip, ExpenseReceipt::sole()]))->assertForbidden();
    }

    public function test_no_receipts_before_the_traveller_returns(): void
    {
        $this->trip->update(['state' => TripState::NEW]);

        $this->upload(ReceiptKind::OTHER, [$this->pdf('skoro.pdf')])->assertForbidden();
    }

    // ----------------------------------------------------------------------------------------------

    private function upload(ReceiptKind $kind, array $files): TestResponse
    {
        return $this->actingAs($this->trip->user)
            ->postJson(route('trip.receipts.store', $this->trip), ['kind' => $kind->value, 'files' => $files]);
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    private function receiptOnTrip(): ExpenseReceipt
    {
        $path = 'receipts/'.$this->trip->id.'/'.uniqid().'.pdf';
        Storage::disk('uploads')->put($path, 'pdf');

        return ExpenseReceipt::create([
            'business_trip_id' => $this->trip->id, 'kind' => ReceiptKind::OTHER, 'original_name' => 'x.pdf',
            'stored_path' => $path, 'size_bytes' => 3, 'uploaded_by' => $this->trip->user_id,
        ]);
    }

    /** @return list<string> sorted names of the entries */
    private function zipEntries(TestResponse $response): array
    {
        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        sort($names);

        return $names;
    }
}
