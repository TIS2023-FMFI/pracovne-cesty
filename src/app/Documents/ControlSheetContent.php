<?php

namespace App\Documents;

use App\Enums\PositionTitle;
use App\Models\BusinessTrip;
use App\Models\Staff;
use App\Support\DocumentSettings;
use App\Support\PrintableText;
use App\ValueObjects\Iban;

/**
 * What the control sheet template (resources/templates/kontrolny_list.docx, task 1.6.6) gets for its marks:
 * the parts that were yellow in the secretariat's sample, taken from the trip, its SPP symbol and conference
 * fee, the functionaries and the document settings.
 */
final class ControlSheetContent
{
    private const PURPOSE = 'Úhrada vložného';

    /** "350" or "350,50" (also with a dot): an amount the sheet writes the accountants' way. */
    private const PLAIN_AMOUNT = '/^(\d+)(?:[.,](\d{1,2}))?$/';

    private function __construct(
        private readonly BusinessTrip $trip,
        private readonly DocumentSettings $settings,
        private readonly ?int $userIdWithoutGrantee,
    ) {
    }

    public static function of(BusinessTrip $trip, DocumentSettings $settings): self
    {
        return new self($trip, $settings, config('cesty.spp_symbol_without_grantee_user_id'));
    }

    /** @return array<string, string> mark => text */
    public function values(): array
    {
        $symbol = $this->trip->sppSymbol;
        $usualSource = $this->settings->value('funding_source');

        return PrintableText::cleanAll([
            'zamestnanec' => $this->trip->user->nameWithDegrees(),
            'popis' => self::PURPOSE.' – '.$this->trip->user->last_name.' - '.$this->trip->sofia_id.';',
            'spp_prvok' => $symbol->spp_symbol ?? '',
            'funkcna_oblast' => $symbol->functional_region ?? '',
            'stredisko' => $symbol->financial_centre ?? '',
            'zdroj' => $symbol?->fundingSource($usualSource) ?? $usualSource,
            'suma' => self::amount((string) $this->trip->conferenceFee->amount),
            'dodavatel' => $this->supplier(),
            'riesitel' => $this->grantee(),
            'veduci_utvaru' => self::functionary(PositionTitle::DAI_CHAIR),
            'rozpoctar' => self::functionary(PositionTitle::FINANCIAL_DIRECTOR),
            'vyjadrenie_veduceho' => self::functionary(PositionTitle::SECRETARY),
            'datum' => $this->requestDate(),
            'dph' => $this->settings->value('vat_rate'),
            'predpis' => $this->settings->value('internal_regulation'),
        ]);
    }

    /** "=350,-€" for whole euros, "=350,50 €" with cents; anything else (a currency, a note) as typed. */
    private static function amount(string $typed): string
    {
        if (preg_match(self::PLAIN_AMOUNT, trim($typed), $parts) !== 1) {
            return $typed;
        }
        $cents = str_pad($parts[2] ?? '', 2, '0');

        return $cents === '' || $cents === '00' ? "={$parts[1]},-€" : "={$parts[1]},{$cents} €";
    }

    /** The organiser the fee is paid to, with everything the sheet asks for that the trip knows. */
    private function supplier(): string
    {
        $fee = $this->trip->conferenceFee;

        return collect([
            $fee->organiser_name,
            $fee->organiser_address,
            filled($fee->ico) ? 'IČO: '.$fee->ico : null,
            filled((string) $fee->iban) ? 'IBAN: '.Iban::of((string) $fee->iban)->grouped() : null,
        ])->filter(fn ($part) => filled($part))->join(', ');
    }

    /** Empty for the placeholder grantee of SPP symbols whose grantee is filled in by hand. */
    private function grantee(): string
    {
        $grantee = $this->trip->sppSymbol?->granteeUser;

        return $grantee === null || $grantee->id === $this->userIdWithoutGrantee ? '' : $grantee->nameWithDegrees();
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
