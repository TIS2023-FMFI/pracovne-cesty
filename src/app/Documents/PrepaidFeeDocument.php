<?php

namespace App\Documents;

use App\Enums\PositionTitle;
use App\Models\BusinessTrip;
use App\Models\Staff;
use App\Support\DocumentSettings;
use App\ValueObjects\FeeAmount;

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
            'datum' => $this->requestDate(),
        ];
    }

    protected function feeAmount(): FeeAmount
    {
        return FeeAmount::of((string) $this->trip->conferenceFee->amount);
    }

    private static function functionary(PositionTitle $position): string
    {
        return Staff::where('position', $position)->value('incumbent_name') ?? '';
    }

    /** When the fee was requested (Peter, 24. 11., to be confirmed in O52); older fees fall back to the trip. */
    private function requestDate(): string
    {
        return ($this->trip->conferenceFee->created_at ?? $this->trip->created_at)->format('d.m.Y');
    }
}
