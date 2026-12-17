<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentType;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;
use Tests\Support\PdfText;
use Tests\Support\XlsxText;

/**
 * Which document can be printed for which trip, and how printing copes with unusual data.
 * Needs a TeX installation; skipped where there is none.
 */
class DocumentExportEdgeCasesTest extends DatabaseTestCase
{
    private const PDF_CONTENT_TYPE = 'application/pdf';

    private const PRINTING_FAILED_MESSAGE = 'Dokument sa nepodarilo vytvoriť.';

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_executable(config('laratex.binPath'))) {
            $this->markTestSkipped('pdflatex is not installed at '.config('laratex.binPath'));
        }
    }

    // Which document for which trip --------------------------------------------------------------

    public function test_the_affidavit_is_only_for_trips_abroad(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->export($trip, DocumentType::FOREIGN_TRIP_AFFIDAVIT)->assertForbidden();
    }

    public function test_the_compensation_agreement_is_only_for_external_travellers(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->export($trip, DocumentType::COMPENSATION_AGREEMENT)->assertForbidden();
    }

    public static function conferenceFeeDocuments(): array
    {
        return ['control sheet' => [DocumentType::CONTROL_SHEET], 'payment order' => [DocumentType::PAYMENT_ORDER]];
    }

    #[DataProvider('conferenceFeeDocuments')]
    public function test_conference_fee_documents_need_a_prepaid_fee(DocumentType $document): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->export($trip, $document)->assertForbidden();
    }

    public static function reports(): array
    {
        return ['domestic' => [DocumentType::DOMESTIC_REPORT, false], 'foreign' => [DocumentType::FOREIGN_REPORT, true]];
    }

    #[DataProvider('reports')]
    public function test_a_report_is_printed_only_after_it_was_filed(DocumentType $report, bool $abroad): void
    {
        $factory = $abroad ? BusinessTrip::factory()->foreign() : BusinessTrip::factory();

        $this->export($factory->confirmed()->create(), $report)->assertForbidden();
        $this->assertPdf($this->export($factory->closed()->create(), $report));
    }

    public function test_each_report_only_for_its_kind_of_trip(): void
    {
        $this->export(BusinessTrip::factory()->foreign()->completed()->create(), DocumentType::DOMESTIC_REPORT)->assertForbidden();
        $this->export(BusinessTrip::factory()->completed()->create(), DocumentType::FOREIGN_REPORT)->assertForbidden();
    }

    public function test_an_unknown_document_type_is_not_found(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)->get(route('trip.export', ['trip' => $trip, 'fileType' => 99]))->assertNotFound();
    }

    public static function unusableDocumentTypes(): array
    {
        return ['missing' => [[]], 'not a number' => [['fileType' => 'abc']]];
    }

    #[DataProvider('unusableDocumentTypes')]
    public function test_a_missing_or_non_numeric_document_type_is_not_found(array $query): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)->get(route('trip.export', ['trip' => $trip] + $query))->assertNotFound();
    }

    public function test_the_secretariat_prints_documents_of_any_trip(): void
    {
        $trip = BusinessTrip::factory()->foreign()->confirmed()->create();

        $response = $this->actingAs(User::factory()->secretariat()->create())
            ->get(route('trip.export', ['trip' => $trip, 'fileType' => DocumentType::FOREIGN_TRIP_AFFIDAVIT->value]));

        $this->assertPdf($response);
    }

    // Unusual data -------------------------------------------------------------------------------

    public function test_characters_with_a_meaning_in_latex_are_printed_as_text(): void
    {
        $trip = BusinessTrip::factory()->completed()->create([
            'place' => 'Research & Development 100% #1 $ _ { } ~ ^ \\',
            'conclusion' => 'Výsledky: 50% hotové & odoslané #2',
        ]);

        $this->assertPdf($this->export($trip, DocumentType::DOMESTIC_REPORT));
    }

    public function test_slovak_diacritics_are_printed(): void
    {
        $trip = BusinessTrip::factory()->completed()->create(['place' => 'Ľubochňa, Žiar nad Hronom', 'conclusion' => 'Účasť – ďakujeme.']);

        $text = PdfText::of($this->export($trip, DocumentType::DOMESTIC_REPORT)->assertOk());

        $this->assertStringContainsString('Ľubochňa, Žiar nad Hronom', $text);
        $this->assertStringContainsString('Účasť – ďakujeme.', $text);
    }

    public function test_a_long_conclusion_still_prints(): void
    {
        $trip = BusinessTrip::factory()->completed()->create(['conclusion' => str_repeat('Dlhá správa z cesty. ', 230)]);

        $this->assertPdf($this->export($trip, DocumentType::DOMESTIC_REPORT));
    }

    public static function invisibleCharacters(): array
    {
        return [
            'zero-width space' => ["\u{200B}"],
            'soft hyphen' => ["\u{00AD}"],
            'byte order mark' => ["\u{FEFF}"],
            'left-to-right mark' => ["\u{200E}"],
            'vertical tab' => ["\x0B"],
            'line separator' => ["\u{2028}"],
            'paragraph separator' => ["\u{2029}"],
        ];
    }

    #[DataProvider('invisibleCharacters')]
    public function test_characters_invisible_in_the_form_are_left_out_of_the_document(string $invisible): void
    {
        $trip = BusinessTrip::factory()->completed()->create(['conclusion' => "Text s neviditeľným{$invisible}znakom"]);

        $text = PdfText::of($this->export($trip, DocumentType::DOMESTIC_REPORT)->assertOk());

        $this->assertStringContainsString('Text s neviditeľnýmznakom', $text);
    }

    public function test_line_breaks_in_the_conclusion_survive(): void
    {
        $trip = BusinessTrip::factory()->completed()->create(['conclusion' => "Prvý riadok\nDruhý riadok"]);

        $text = PdfText::of($this->export($trip, DocumentType::DOMESTIC_REPORT)->assertOk());

        $this->assertStringContainsString('Prvý riadok', $text);
        $this->assertStringContainsString('Druhý riadok', $text);
    }

    public function test_an_identifier_with_a_slash_is_printed_with_a_dash_in_the_file_name(): void
    {
        $trip = BusinessTrip::factory()->foreign()->confirmed()->create(['sofia_id' => '2026/0457']);

        $response = $this->export($trip, DocumentType::FOREIGN_TRIP_AFFIDAVIT);

        $this->assertStringContainsString('2026-0457', $response->headers->get('content-disposition'));
        $this->assertPdf($response);
    }

    public function test_a_one_day_trip_prints_the_meals_of_that_day(): void
    {
        $trip = BusinessTrip::factory()->completed()
            ->between(now()->subDays(3)->setTime(6, 0), now()->subDays(3)->setTime(22, 0))->create();

        $this->assertPdf($this->export($trip, DocumentType::DOMESTIC_REPORT));
    }

    public function test_meal_flags_shorter_than_the_trip_print_the_missing_days_as_claimed(): void
    {
        $trip = BusinessTrip::factory()->completed()
            ->between(now()->subDays(10)->setTime(8, 0), now()->subDays(8)->setTime(18, 0))->create();
        $trip->forceFill(['not_reimbursed_meals' => '100'])->save();

        $text = PdfText::of($this->export($trip, DocumentType::DOMESTIC_REPORT)->assertOk());

        $this->assertStringContainsString('Zrážky zo stravného', $text);
        $this->assertStringContainsString(now()->subDays(8)->format('d.m.'), $text);
    }

    // Today every trip has an SPP symbol (required in the form), but "bez náhrady" trips (release 1.5) will not.
    #[DataProvider('reports')]
    public function test_a_report_without_an_spp_symbol_is_printed(DocumentType $report, bool $abroad): void
    {
        $factory = $abroad ? BusinessTrip::factory()->foreign() : BusinessTrip::factory();
        $trip = $factory->completed()->create(['spp_symbol_id' => null, 'place' => 'Ľubochňa']);

        $response = $this->export($trip, $report)->assertOk();

        $this->assertStringContainsString('Ľubochňa', PdfText::of($response));
    }

    public function test_a_payment_order_without_an_organiser_iban_still_prints(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create([
            'conference_fee_id' => ConferenceFee::factory()->state(['iban' => '', 'ico' => null]),
        ]);

        // An Excel workbook since 1.6.3; the account is simply left empty
        $this->assertStringContainsString('Vyplatiť komu', XlsxText::of($this->export($trip, DocumentType::PAYMENT_ORDER)->assertOk()));
    }

    // --------------------------------------------------------------------------------------------

    private function export(BusinessTrip $trip, DocumentType $document): TestResponse
    {
        return $this->actingAs($trip->user)
            ->get(route('trip.export', ['trip' => $trip, 'fileType' => $document->value]));
    }

    private function assertExportFailedBecause(TestResponse $response, string $cause): void
    {
        $response->assertStatus(500);
        $response->assertExactJson(['error' => self::PRINTING_FAILED_MESSAGE]);
        Log::shouldHaveReceived('error')->withArgs(
            fn ($message, $context = []) => isset($context['exception'])
                && str_contains($context['exception']->getMessage(), $cause)
        );
    }

    private function assertPdf(TestResponse $response): void
    {
        $response->assertOk();
        $response->assertHeader('content-type', self::PDF_CONTENT_TYPE);
        File::delete($response->baseResponse->getFile()->getPathname());
    }
}
