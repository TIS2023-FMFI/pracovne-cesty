<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentType;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use Database\Factories\BusinessTripFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;
use Tests\Support\PdfText;

/**
 * The reports mark a conference fee that was paid in advance (a payment order was generated) with "(PR)",
 * so the secretariat sees it must not be reimbursed again. Needs pdflatex and pdftotext.
 */
class PrepaidConferenceFeeMarkTest extends DatabaseTestCase
{
    private const FEE = 'EUR 350.00';

    private const PREPAID_MARK = '(PR)';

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

    public static function reports(): array
    {
        return [
            'domestic' => [DocumentType::DOMESTIC_REPORT, false],
            'foreign' => [DocumentType::FOREIGN_REPORT, true],
        ];
    }

    #[DataProvider('reports')]
    public function test_a_prepaid_conference_fee_is_marked_in_the_report(DocumentType $report, bool $abroad): void
    {
        $text = $this->reportText($this->completedTrip($abroad, withPrepaidFee: true), $report);

        $this->assertStringContainsString(self::FEE.' '.self::PREPAID_MARK, $text);
    }

    #[DataProvider('reports')]
    public function test_without_a_prepaid_fee_nothing_is_marked(DocumentType $report, bool $abroad): void
    {
        $text = $this->reportText($this->completedTrip($abroad, withPrepaidFee: false), $report);

        $this->assertStringNotContainsString(self::PREPAID_MARK, $text);
    }

    private function completedTrip(bool $abroad, bool $withPrepaidFee): BusinessTrip
    {
        /** @var BusinessTripFactory $factory */
        $factory = ($abroad ? BusinessTrip::factory()->foreign() : BusinessTrip::factory())->completed();

        if ($withPrepaidFee) {
            $factory = $factory->state(['conference_fee_id' => ConferenceFee::factory()->state([
                'organiser_name' => 'ACM',
                'organiser_address' => '1601 Broadway, New York',
                'ico' => null,
                'amount' => self::FEE,
            ])]);
        }

        return $factory->create();
    }

    private function reportText(BusinessTrip $trip, DocumentType $report): string
    {
        $response = $this->actingAs($trip->user)
            ->get(route('trip.export', ['trip' => $trip, 'fileType' => $report->value]))
            ->assertOk();

        return PdfText::of($response);
    }
}
