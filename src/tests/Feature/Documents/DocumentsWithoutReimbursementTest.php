<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentType;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\SppSymbol;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;
use Tests\Support\PdfText;

/**
 * A trip "bez náhrady" pays nothing out: it has no control sheet and no payment order, its reports say
 * "Bez náhrady" instead of the amounts, and the SPP symbol of a secretary-owned grantee prints no name.
 * Needs pdflatex and pdftotext.
 */
class DocumentsWithoutReimbursementTest extends DatabaseTestCase
{
    private const WITHOUT_REIMBURSEMENT_TEXT = 'Bez náhrady';

    private const NOT_CLAIMED_TEXT = 'Nenárokujem si';

    private const GRANTEE_LAST_NAME = 'Grantovský';

    private const CONFIG_KEY = 'cesty.spp_symbol_without_grantee_user_id';

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_executable(config('laratex.binPath'))) {
            $this->markTestSkipped('pdflatex is not installed at '.config('laratex.binPath'));
        }
        if (! PdfText::isAvailable()) {
            $this->markTestSkipped('pdftotext is not installed');
        }
    }

    public static function documentsOfAPaidTripOnly(): array
    {
        return [
            'control sheet' => [DocumentType::CONTROL_SHEET],
            'payment order' => [DocumentType::PAYMENT_ORDER],
        ];
    }

    public static function reports(): array
    {
        return [
            'domestic' => [DocumentType::DOMESTIC_REPORT, false],
            'foreign' => [DocumentType::FOREIGN_REPORT, true],
        ];
    }

    #[DataProvider('documentsOfAPaidTripOnly')]
    public function test_a_trip_without_reimbursement_has_no_such_document_even_with_a_conference_fee(DocumentType $document): void
    {
        $trip = $this->tripWithoutReimbursement(['conference_fee_id' => ConferenceFee::factory()->create()->id]);

        $this->actingAs($trip->user)
            ->get(route('trip.export', ['trip' => $trip, 'fileType' => $document->value]))
            ->assertForbidden();
    }

    #[DataProvider('documentsOfAPaidTripOnly')]
    public function test_the_edit_page_of_a_trip_without_reimbursement_links_no_such_document(DocumentType $document): void
    {
        $trip = $this->tripWithoutReimbursement(['conference_fee_id' => ConferenceFee::factory()->create()->id]);

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))
            ->assertOk()
            ->assertDontSee(route('trip.export', ['trip' => $trip, 'fileType' => $document->value]), false);
    }

    #[DataProvider('documentsOfAPaidTripOnly')]
    public function test_the_edit_page_of_an_ordinary_trip_with_a_conference_fee_still_links_the_document(DocumentType $document): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create(['conference_fee_id' => ConferenceFee::factory()->create()->id]);

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))
            ->assertSee(route('trip.export', ['trip' => $trip, 'fileType' => $document->value]), false);
    }

    #[DataProvider('reports')]
    public function test_the_report_of_a_trip_without_reimbursement_says_so(DocumentType $report, bool $abroad): void
    {
        $trip = $this->tripWithoutReimbursement([], $abroad);

        $text = $this->textOf($trip, $report);

        $this->assertStringContainsString(self::WITHOUT_REIMBURSEMENT_TEXT, $text);
        $this->assertStringNotContainsString(self::NOT_CLAIMED_TEXT, $text);
        $this->assertStringNotContainsString('Zrážky zo stravného', $text);
    }

    #[DataProvider('reports')]
    public function test_the_report_of_an_ordinary_trip_does_not_say_so(DocumentType $report, bool $abroad): void
    {
        $trip = ($abroad ? BusinessTrip::factory()->foreign() : BusinessTrip::factory())->completed()->create();

        $this->assertStringNotContainsString(self::WITHOUT_REIMBURSEMENT_TEXT, $this->textOf($trip, $report));
    }

    public function test_the_compensation_agreement_of_an_extern_prints_no_grantee_when_the_grantee_is_the_configured_user(): void
    {
        $trip = $this->externTripWithGrantee();
        config([self::CONFIG_KEY => $trip->sppSymbol->grantee]);

        $text = $this->textOf($trip, DocumentType::COMPENSATION_AGREEMENT);

        $this->assertStringNotContainsString(self::GRANTEE_LAST_NAME, $text);
    }

    public function test_the_compensation_agreement_of_an_extern_prints_the_name_of_any_other_grantee(): void
    {
        $trip = $this->externTripWithGrantee();
        config([self::CONFIG_KEY => $trip->sppSymbol->grantee + 1]);

        $text = $this->textOf($trip, DocumentType::COMPENSATION_AGREEMENT);

        $this->assertStringContainsString(self::GRANTEE_LAST_NAME, $text);
    }

    public function test_the_configured_user_without_grantee_defaults_to_the_secretary_of_the_faculty(): void
    {
        $this->assertSame(13, config(self::CONFIG_KEY));
    }

    private function tripWithoutReimbursement(array $attributes = [], bool $abroad = false): BusinessTrip
    {
        $factory = $abroad ? BusinessTrip::factory()->foreign() : BusinessTrip::factory();
        $withoutReimbursement = ['without_reimbursement' => true, 'spp_symbol_id' => null] + $attributes;

        return (isset($attributes['conference_fee_id']) ? $factory->confirmed() : $factory->completed())
            ->create($withoutReimbursement);
    }

    private function externTripWithGrantee(): BusinessTrip
    {
        $grantee = User::factory()->employee()->create(['last_name' => self::GRANTEE_LAST_NAME]);

        return BusinessTrip::factory()->confirmed()->create([
            'user_id' => User::factory()->extern()->create()->id,
            'spp_symbol_id' => SppSymbol::factory()->active()->create(['grantee' => $grantee->id])->id,
        ])->load('sppSymbol');
    }

    private function textOf(BusinessTrip $trip, DocumentType $document): string
    {
        return PdfText::of(
            $this->actingAs($trip->user)
                ->get(route('trip.export', ['trip' => $trip, 'fileType' => $document->value]))
                ->assertOk()
        );
    }
}
