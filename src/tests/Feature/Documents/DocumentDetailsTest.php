<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentType;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\SppSymbol;
use App\Models\User;
use App\Support\DocumentSettings;
use Tests\DatabaseTestCase;
use Tests\Support\DocxText;
use Tests\Support\PdfText;
use Tests\Support\TripForm;
use Tests\Support\XlsxText;

/**
 * Details the new control sheet and payment order need (task 1.6.5): titles after the name, the funding
 * source of an SPP symbol with a default from the settings, the VAT rate and the organisational unit.
 */
class DocumentDetailsTest extends DatabaseTestCase
{
    private const DEFAULT_SOURCE = '111';

    private const OWN_SOURCE = '1AC1';

    private const UNIT = 'Katedra aplikovanej informatiky';

    public function test_titles_after_the_name_are_kept_with_the_traveller(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->put(route('profile.update'), TripForm::filledInFor($traveller, [
            'transport_id' => null, 'academic_degrees' => 'prof. RNDr.', 'academic_degrees_after' => 'PhD.',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('PhD.', $traveller->fresh()->academic_degrees_after);
    }

    public function test_a_name_reads_titles_before_and_after_it(): void
    {
        $person = User::factory()->make([
            'first_name' => 'Roman', 'last_name' => 'Ďurikovič',
            'academic_degrees' => 'prof. RNDr.', 'academic_degrees_after' => 'PhD.',
        ]);
        $plain = User::factory()->make(['first_name' => 'Ján', 'last_name' => 'Novák',
            'academic_degrees' => null, 'academic_degrees_after' => null]);

        $this->assertSame('prof. RNDr. Roman Ďurikovič, PhD.', $person->nameWithDegrees());
        $this->assertSame('Ján Novák', $plain->nameWithDegrees());
    }

    public function test_the_control_sheet_names_the_grantee_with_titles_after_the_name(): void
    {
        $this->skipWithoutPdfTools();
        $grantee = User::factory()->employee()->create([
            'first_name' => 'Tatiana', 'last_name' => 'Jajcayová',
            'academic_degrees' => 'doc. RNDr.', 'academic_degrees_after' => 'PhD.',
        ]);
        $trip = $this->tripWithFee(SppSymbol::factory()->active()->create(['grantee' => $grantee->id]));

        $this->assertStringContainsString('doc. RNDr. Tatiana Jajcayová, PhD.', $this->text($trip, DocumentType::CONTROL_SHEET));
    }

    public function test_the_funding_source_of_the_spp_symbol_is_printed(): void
    {
        $this->skipWithoutPdfTools();
        $trip = $this->tripWithFee(SppSymbol::factory()->active()->create(['source' => self::OWN_SOURCE]));

        $this->assertStringContainsString(self::OWN_SOURCE, $this->text($trip, DocumentType::CONTROL_SHEET));
        $this->assertStringContainsString(self::OWN_SOURCE, $this->text($trip, DocumentType::PAYMENT_ORDER));
    }

    public function test_without_its_own_source_the_default_from_the_settings_is_printed(): void
    {
        $this->skipWithoutPdfTools();
        $trip = $this->tripWithFee(SppSymbol::factory()->active()->create(['source' => null]));

        $this->assertMatchesRegularExpression('/\b'.self::DEFAULT_SOURCE.'\b/', $this->text($trip, DocumentType::CONTROL_SHEET));

        DocumentSettings::store(['funding_source' => '131L']);

        $this->assertStringContainsString('131L', $this->text($trip, DocumentType::PAYMENT_ORDER));
    }

    public function test_the_organisational_unit_is_printed_only_on_the_payment_order(): void
    {
        $this->skipWithoutPdfTools();
        $trip = $this->tripWithFee(SppSymbol::factory()->active()->create());

        $this->assertStringContainsString(self::UNIT, $this->text($trip, DocumentType::PAYMENT_ORDER));
        $this->assertStringNotContainsString(self::UNIT, $this->text($trip, DocumentType::CONTROL_SHEET));
    }

    public function test_the_control_sheet_names_the_vat_rate_from_the_settings(): void
    {
        $this->skipWithoutPdfTools();
        $trip = $this->tripWithFee(SppSymbol::factory()->active()->create());

        $this->assertStringContainsString('vrátane 23% DPH', $this->text($trip, DocumentType::CONTROL_SHEET));
    }

    // ----------------------------------------------------------------------------------------------

    private function tripWithFee(SppSymbol $symbol): BusinessTrip
    {
        return BusinessTrip::factory()->confirmed()->create([
            'conference_fee_id' => ConferenceFee::factory(), 'spp_symbol_id' => $symbol->id,
        ]);
    }

    private function text(BusinessTrip $trip, DocumentType $document): string
    {
        $response = $this->actingAs($trip->user)
            ->get(route('trip.export', ['trip' => $trip, 'fileType' => $document->value]))->assertOk();

        // The control sheet is a Word document since 1.6.6, the payment order an Excel workbook since 1.6.3
        return match ($document) {
            DocumentType::CONTROL_SHEET => DocxText::of($response),
            DocumentType::PAYMENT_ORDER => XlsxText::of($response),
            default => PdfText::of($response),
        };
    }

    private function skipWithoutPdfTools(): void
    {
        if (! is_executable(config('laratex.binPath')) || ! PdfText::isAvailable()) {
            $this->markTestSkipped('pdflatex or pdftotext is not installed');
        }
    }
}
