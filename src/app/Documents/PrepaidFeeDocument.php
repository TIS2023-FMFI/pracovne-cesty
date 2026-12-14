<?php

namespace App\Documents;

use App\Enums\PositionTitle;
use App\Models\BusinessTrip;
use App\Models\Staff;
use App\Support\DocumentSettings;
use App\ValueObjects\EuroAmount;

/**
 * What the control sheet and the payment order for a conference fee paid in advance have in common: the
 * budget lines of the SPP symbol, the three functionaries who sign and the date (both templates use the
 * same marks for them). Each document adds its own marks in values().
 */
abstract class PrepaidFeeDocument
{
    final protected function __construct(
        protected readonly BusinessTrip $trip,
        protected readonly DocumentSettings $settings,
    ) {
    }

    public static function of(BusinessTrip $trip, DocumentSettings $settings): static
    {
        return new static($trip, $settings);
    }

    /** @return array<string, string> mark => text */
    abstract public function values(): array;

    /** @return array<string, string> */
    protected function sharedValues(): array
    {
        $symbol = $this->trip->sppSymbol;
        $usualSource = $this->settings->value('funding_source');

        return [
            'spp_prvok' => $symbol->spp_symbol ?? '',
            'funkcna_oblast' => $symbol->functional_region ?? '',
            'stredisko' => $symbol->financial_centre ?? '',
            'zdroj' => $symbol?->fundingSource($usualSource) ?? $usualSource,
            'veduci_utvaru' => self::functionary(PositionTitle::DAI_CHAIR),
            'rozpoctar' => self::functionary(PositionTitle::FINANCIAL_DIRECTOR),
            'vyjadrenie_veduceho' => self::functionary(PositionTitle::SECRETARY),
            'datum' => self::today(),
        ];
    }

    protected function feeAmount(): EuroAmount
    {
        return EuroAmount::of((string) $this->trip->conferenceFee->amount);
    }

    private static function functionary(PositionTitle $position): string
    {
        return Staff::where('position', $position)->value('incumbent_name') ?? '';
    }

    /** The day the document is made (Peter, 25. 11., O52). */
    private static function today(): string
    {
        return now()->format('d.m.Y');
    }
}
