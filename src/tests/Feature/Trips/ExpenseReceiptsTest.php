<?php

namespace Tests\Feature\Trips;

use App\Enums\ReceiptKind;
use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\ExpenseReceipt;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;
use ZipArchive;

/**
 * Receipts for the expenses of a trip (release 1.8, #214, O20): several files to each of travel, accommodation,
 * participation fee, insurance and other expenses; Word, Excel, PDF, pictures and OpenDocument.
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

    public function test_the_traveller_files_the_report_with_several_receipts_per_expense(): void
    {
        $this->fileReport([
            'travelling' => [$this->pdf('listok-tam.pdf'), $this->pdf('listok-spat.pdf')],
            'other' => [UploadedFile::fake()->create('parkovne.xlsx', 12)],
        ])->assertSessionHasNoErrors();

        $receipts = $this->trip->receipts()->get();
        $this->assertCount(3, $receipts);
        $this->assertSame(['listok-spat.pdf', 'listok-tam.pdf'], $receipts->where('kind', ReceiptKind::TRAVELLING)->pluck('original_name')->sort()->values()->all());
        $this->assertSame($this->trip->user_id, $receipts->first()->uploaded_by);
        $receipts->each(fn (ExpenseReceipt $receipt) => Storage::disk('uploads')->assertExists($receipt->stored_path));
    }

    public function test_the_advance_takes_no_receipts(): void
    {
        $this->fileReport(['advance' => [$this->pdf('zaloha.pdf')]])->assertSessionHasErrors('receipts');

        $this->assertSame(0, ExpenseReceipt::count());
    }

    public function test_a_program_is_not_accepted_as_a_receipt(): void
    {
        // A real file: a fake one reports the content type of its name, not of its content
        $path = tempnam(sys_get_temp_dir(), 'receipt');
        file_put_contents($path, '<?php echo "hi"; ?>');

        $this->fileReport(['other' => [new UploadedFile($path, 'blocek.pdf', null, UPLOAD_ERR_OK, true)]])
            ->assertSessionHasErrors('receipts.other.0');
    }

    public function test_receipts_appear_on_the_trip_page_with_their_expense(): void
    {
        $this->fileReport(['accommodation' => [$this->pdf('hotel.pdf')]]);
        $receipt = ExpenseReceipt::sole();

        $this->actingAs($this->trip->user)->get(route('trip.edit', $this->trip))
            ->assertSee('hotel.pdf')
            ->assertSee(route('trip.receipt', [$this->trip, $receipt]), false)
            ->assertSee(route('trip.receipts', $this->trip), false);
    }

    public function test_the_traveller_and_the_secretariat_download_a_receipt_but_nobody_else(): void
    {
        $this->fileReport(['insurance' => [$this->pdf('poistka.pdf')]]);
        $receipt = ExpenseReceipt::sole();
        $url = route('trip.receipt', [$this->trip, $receipt]);

        $this->actingAs($this->trip->user)->get($url)->assertOk()->assertDownload('poistka.pdf');
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
        $this->actingAs(User::factory()->employee()->create())->get($url)->assertForbidden();
    }

    public function test_a_receipt_is_reached_only_through_its_own_trip(): void
    {
        $this->fileReport(['insurance' => [$this->pdf('poistka.pdf')]]);
        $foreignTrip = BusinessTrip::factory()->confirmed()->create(['user_id' => $this->trip->user_id]);

        $this->actingAs($this->trip->user)->get(route('trip.receipt', [$foreignTrip, ExpenseReceipt::sole()]))
            ->assertNotFound();
    }

    public function test_all_receipts_of_a_trip_download_as_one_zip_sorted_by_expense(): void
    {
        $this->fileReport([
            'travelling' => [$this->pdf('listok.pdf'), $this->pdf('listok.pdf')],
            'participation' => [$this->pdf('faktura.pdf')],
        ]);

        $response = $this->actingAs(User::factory()->admin()->create())->get(route('trip.receipts', $this->trip))->assertOk();

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        sort($names);
        $this->assertSame(['Cestovné/listok (2).pdf', 'Cestovné/listok.pdf', 'Vložné/faktura.pdf'], $names);
    }

    public function test_the_traveller_removes_a_mistaken_receipt_before_filing_the_report(): void
    {
        $receipt = $this->receiptOnTrip();

        $this->actingAs($this->trip->user)->delete(route('trip.receipt.delete', [$this->trip, $receipt]))->assertRedirect();

        $this->assertModelMissing($receipt);
        Storage::disk('uploads')->assertMissing($receipt->stored_path);
    }

    public function test_after_the_report_only_the_secretariat_changes_receipts_until_the_trip_is_closed(): void
    {
        $receipt = $this->receiptOnTrip();
        $this->trip->update(['state' => TripState::COMPLETED]);

        $this->actingAs($this->trip->user)->delete(route('trip.receipt.delete', [$this->trip, $receipt]))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->delete(route('trip.receipt.delete', [$this->trip, $receipt]))->assertRedirect();

        $other = $this->receiptOnTrip();
        $this->trip->update(['state' => TripState::CLOSED]);
        $this->actingAs(User::factory()->admin()->create())->delete(route('trip.receipt.delete', [$this->trip, $other]))->assertForbidden();
    }

    public function test_the_secretariat_adds_receipts_to_a_filed_report(): void
    {
        $this->trip->update(['state' => TripState::COMPLETED]);
        $secretariat = User::factory()->admin()->create();

        $this->actingAs($secretariat)
            ->put(route('trip.update', $this->trip), TripForm::filledInFor($this->trip->user,
                TripForm::reportFor($this->trip, ['receipts' => ['other' => [$this->pdf('doplnene.pdf')]]])))
            ->assertSessionHasNoErrors();

        $this->assertSame($secretariat->id, ExpenseReceipt::sole()->uploaded_by);
    }

    public function test_a_receipt_over_the_size_limit_or_of_another_type_is_refused(): void
    {
        $this->fileReport(['other' => [UploadedFile::fake()->create('velky.pdf', 10241)]])->assertSessionHasErrors('receipts.other.0');
        $this->fileReport(['other' => [UploadedFile::fake()->create('program.exe', 5)]])->assertSessionHasErrors('receipts.other.0');

        $this->assertSame(0, ExpenseReceipt::count());
    }

    public function test_word_excel_and_opendocument_receipts_are_accepted_for_any_expense(): void
    {
        $this->fileReport([
            'accommodation' => [UploadedFile::fake()->create('hotel.docx', 5)],
            'participation' => [UploadedFile::fake()->create('faktura.ods', 5)],
            'insurance' => [UploadedFile::fake()->create('poistka.xls', 5)],
        ])->assertSessionHasNoErrors();

        $this->assertSame(3, ExpenseReceipt::count());
    }

    public function test_at_most_ten_receipts_per_expense_also_over_several_saves(): void
    {
        foreach (range(1, 9) as $i) {
            $this->receiptOnTrip();
        }

        $this->fileReport(['other' => [$this->pdf('10.pdf'), $this->pdf('11.pdf')]])->assertSessionHasErrors('receipts.other');
        $this->fileReport(['other' => [$this->pdf('10.pdf')]])->assertSessionHasNoErrors();
    }

    public function test_an_empty_receipt_field_is_not_an_error(): void
    {
        $this->actingAs($this->trip->user)
            ->put(route('trip.update', $this->trip), TripForm::reportFor($this->trip, ['receipts' => ['other' => ['']]]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    public function test_a_file_name_too_long_to_keep_is_refused(): void
    {
        $this->fileReport(['other' => [$this->pdf(str_repeat('a', 252).'.pdf')]])->assertSessionHasErrors('receipts.other.0');
    }

    public function test_the_traveller_cannot_add_receipts_after_filing_the_report(): void
    {
        $this->trip->update(['state' => TripState::COMPLETED]);

        $this->fileReport(['other' => [$this->pdf('neskoro.pdf')]])->assertForbidden();
        $this->assertSame(0, ExpenseReceipt::count());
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

    public function test_names_differing_only_in_capitals_do_not_overwrite_each_other_in_the_zip(): void
    {
        $this->fileReport(['other' => [$this->pdf('Blocek.pdf'), $this->pdf('blocek.pdf')]]);

        $response = $this->actingAs($this->trip->user)->get(route('trip.receipts', $this->trip))->assertOk();

        $zip = new ZipArchive();
        $zip->open($response->baseResponse->getFile()->getPathname());
        $this->assertSame(2, $zip->numFiles);
        $this->assertNotSame(mb_strtolower($zip->getNameIndex(0)), mb_strtolower($zip->getNameIndex(1)));
    }

    // ----------------------------------------------------------------------------------------------

    private function fileReport(array $receipts)
    {
        return $this->actingAs($this->trip->user)
            ->put(route('trip.update', $this->trip), TripForm::reportFor($this->trip, ['receipts' => $receipts]));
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
}
