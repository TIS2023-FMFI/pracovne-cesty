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
use Tests\Support\DocxText;

/**
 * The control sheet as a Word document made from the secretariat's template (task 1.6.6, O19): what was
 * yellow in the template is filled from the trip, its SPP symbol, the functionaries and the document settings.
 */
class ControlSheetDocumentTest extends DatabaseTestCase
{
    private BusinessTrip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        $traveller = User::factory()->employee()->create([
            'first_name' => 'Roman', 'last_name' => 'Ďurikovič',
            'academic_degrees' => 'prof. RNDr.', 'academic_degrees_after' => 'PhD.',
        ]);
        $grantee = User::factory()->employee()->create([
            'first_name' => 'Tatiana', 'last_name' => 'Jajcayová',
            'academic_degrees' => 'doc. RNDr.', 'academic_degrees_after' => 'PhD.',
        ]);
        $symbol = SppSymbol::factory()->active()->create([
            'spp_symbol' => '0771100', 'functional_region' => '09413', 'financial_centre' => '107240',
            'grantee' => $grantee->id, 'source' => null,
        ]);
        $fee = ConferenceFee::factory()->create([
            'organiser_name' => 'Pobočka SES', 'organiser_address' => 'Liptovský Mikuláš',
            'ico' => '12345678', 'iban' => 'SK3112000000198742637541', 'amount' => '350',
        ]);
        $fee->forceFill(['created_at' => Carbon::create(2026, 7, 20, 9)])->save();
        $this->trip = BusinessTrip::factory()->confirmed()->for($traveller)->create([
            'sofia_id' => '72600840', 'spp_symbol_id' => $symbol->id, 'conference_fee_id' => $fee->id,
        ]);
    }

    public function test_the_control_sheet_is_a_word_document(): void
    {
        $response = $this->export();

        // Sent as plain bytes: the main Apache in front of Cesty re-encodes every response whose type mentions xml
        // (mod_xml2enc), which broke the Office files on production; the .docx file name still opens them.
        $response->assertHeader('content-type', 'application/octet-stream');
        $this->assertStringContainsString('_kontrolny_list.docx', $response->headers->get('content-disposition'));
    }

    public function test_the_trip_page_shows_it_as_a_word_document(): void
    {
        $this->actingAs($this->trip->user)->get(route('trip.edit', $this->trip))
            ->assertSee('fa-file-word', false);
    }

    public function test_every_mark_of_the_template_is_filled(): void
    {
        $text = DocxText::of($this->export());

        $this->assertStringNotContainsString('${', $text);
        foreach ([
            'prof. RNDr. Roman Ďurikovič, PhD.',
            'Úhrada vložného – Ďurikovič - 72600840;',
            'vrátane 23% DPH',
            '=350,-€',
            'Pobočka SES, Liptovský Mikuláš, IČO: 12345678, IBAN: SK3112000000198742637541',
            'doc. RNDr. Tatiana Jajcayová, PhD.',
            '111', '09413', '0771100', '107240',
            Staff::where('position', PositionTitle::DAI_CHAIR)->value('incumbent_name'),
            Staff::where('position', PositionTitle::FINANCIAL_DIRECTOR)->value('incumbent_name'),
            Staff::where('position', PositionTitle::SECRETARY)->value('incumbent_name'),
            'vnútornému predpisu č. 1/2023',
        ] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_the_date_is_the_day_the_document_is_made(): void
    {
        $this->travelTo(Carbon::create(2026, 7, 27, 9));

        $text = DocxText::of($this->export());

        $this->assertStringContainsString('Dátum: 27.07.2026', $text);
        $this->assertStringNotContainsString('20.07.2026', $text);
    }

    public function test_an_amount_with_cents_keeps_them(): void
    {
        $this->trip->conferenceFee->update(['amount' => '350,50']);

        $this->assertStringContainsString('=350,50 €', DocxText::of($this->export()));
    }

    public function test_an_amount_that_is_not_a_number_is_printed_as_typed(): void
    {
        $this->trip->conferenceFee->update(['amount' => 'USD 400']);

        $this->assertStringContainsString('USD 400', DocxText::of($this->export()));
    }

    private function export(): TestResponse
    {
        return $this->actingAs($this->trip->user)
            ->get(route('trip.export', ['trip' => $this->trip, 'fileType' => DocumentType::CONTROL_SHEET->value]))
            ->assertOk();
    }
}
