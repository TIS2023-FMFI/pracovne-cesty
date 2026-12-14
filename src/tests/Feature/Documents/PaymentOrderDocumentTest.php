<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentType;
use App\Enums\PositionTitle;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\SppSymbol;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;
use Tests\Support\XlsxText;

/**
 * The payment order as an Excel workbook made from the secretariat's template (task 1.6.3, O19.2): what was
 * red in the template is filled from the trip, its SPP symbol and conference fee, the functionaries and the
 * document settings.
 */
class PaymentOrderDocumentTest extends DatabaseTestCase
{
    private BusinessTrip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        $traveller = User::factory()->employee()->create([
            'first_name' => 'Roman', 'last_name' => 'Ďurikovič',
            'academic_degrees' => 'prof. RNDr.', 'academic_degrees_after' => 'PhD.',
        ]);
        $symbol = SppSymbol::factory()->active()->create([
            'spp_symbol' => '0771100', 'functional_region' => '09413', 'financial_centre' => '107240', 'source' => null,
        ]);
        $fee = ConferenceFee::factory()->create([
            'organiser_name' => 'Katedra elektroniky & spol.', 'organiser_address' => 'Demänová 393, 031 01 Liptovský Mikuláš',
            'iban' => 'SK8409000000000056716622', 'amount' => '350',
        ]);
        $fee->forceFill(['created_at' => Carbon::create(2026, 7, 20, 9)])->save();
        $this->trip = BusinessTrip::factory()->confirmed()->for($traveller)->create([
            'spp_symbol_id' => $symbol->id, 'conference_fee_id' => $fee->id,
        ]);
    }

    public function test_the_payment_order_is_an_excel_workbook(): void
    {
        $response = $this->export();

        // Sent as plain bytes: the main Apache in front of Cesty re-encodes every response whose type mentions xml
        // (mod_xml2enc), which broke the Office files on production; the .xlsx file name still opens them.
        $response->assertHeader('content-type', 'application/octet-stream');
        $this->assertStringContainsString('_platobny_prikaz.xlsx', $response->headers->get('content-disposition'));
    }

    public function test_every_mark_of_the_template_is_filled(): void
    {
        $text = XlsxText::of($this->export());

        $this->assertStringNotContainsString('${', $text);
        foreach ([
            'Univerzita Komenského v Bratislave Rektorát/Fakulta matematiky, fyziky a informatiky, Mlynská dolina, 842 48 Bratislava',
            'Katedra aplikovanej informatiky',
            'Úhrada vložného',
            '350', 'Tristopäťdesiat €',
            'Katedra elektroniky & spol.',
            'Demänová 393, 031 01 Liptovský Mikuláš',
            'SK8409000000000056716622',
            'prof. RNDr. Roman Ďurikovič, PhD.',
            '111', '09413', '0771100', '107240',
            Staff::where('position', PositionTitle::DAI_CHAIR)->value('incumbent_name'),
            Staff::where('position', PositionTitle::FINANCIAL_DIRECTOR)->value('incumbent_name'),
            Staff::where('position', PositionTitle::SECRETARY)->value('incumbent_name'),
        ] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_the_date_is_the_day_the_document_is_made(): void
    {
        $this->travelTo(Carbon::create(2026, 7, 27, 9));

        $text = XlsxText::of($this->export());

        $this->assertStringContainsString('Dátum: 27.07.2026', $text);
        $this->assertStringNotContainsString('20.07.2026', $text);
    }

    public function test_an_amount_with_cents_is_written_out_with_them(): void
    {
        $this->trip->conferenceFee->update(['amount' => '350.5']);

        $text = XlsxText::of($this->export());

        $this->assertStringContainsString('350,50', $text);
        $this->assertStringContainsString('Tristopäťdesiat € a päťdesiat centov', $text);
    }

    public function test_an_amount_that_is_not_a_number_is_printed_as_typed_without_words(): void
    {
        $this->trip->conferenceFee->update(['amount' => 'USD 400']);

        $text = XlsxText::of($this->export());

        $this->assertStringContainsString('USD 400', $text);
        $this->assertStringNotContainsString('Štyristo', $text);
    }

    public function test_a_typed_text_that_looks_like_a_mark_is_printed_as_it_is(): void
    {
        $this->trip->conferenceFee->update(['organiser_name' => 'Konferencia ${iban}']);

        $this->assertStringContainsString('Konferencia ${iban}', XlsxText::of($this->export()));
    }

    public function test_an_amount_too_long_to_be_a_number_is_printed_as_typed(): void
    {
        $this->trip->conferenceFee->update(['amount' => '12345678901234567890']);

        $this->assertStringContainsString('12345678901234567890', XlsxText::of($this->export()));
    }

    public function test_the_trip_page_shows_it_as_an_excel_workbook(): void
    {
        $this->actingAs($this->trip->user)->get(route('trip.edit', $this->trip))
            ->assertSee('fa-file-excel', false);
    }

    private function export(): TestResponse
    {
        return $this->actingAs($this->trip->user)
            ->get(route('trip.export', ['trip' => $this->trip, 'fileType' => DocumentType::PAYMENT_ORDER->value]))
            ->assertOk();
    }
}
