<?php

namespace App\Documents;

use App\Support\PrintableText;

/**
 * What the control sheet template (resources/templates/kontrolny_list.docx, task 1.6.6) gets for its marks:
 * the parts that were yellow in the secretariat's sample.
 */
final class ControlSheetContent extends PrepaidFeeDocument
{
    private const PURPOSE = 'Úhrada vložného';

    public function values(): array
    {
        return PrintableText::cleanAll($this->sharedValues() + [
            'zamestnanec' => $this->trip->user->nameWithDegrees(),
            'popis' => self::PURPOSE.' – '.$this->trip->user->last_name.' - '.$this->trip->sofia_id.';',
            'suma' => $this->feeAmount()->forControlSheet(),
            'dodavatel' => $this->supplier(),
            'riesitel' => $this->grantee(),
            'dph' => $this->settings->value('vat_rate'),
            'predpis' => $this->settings->value('internal_regulation'),
        ]);
    }

    /** The organiser the fee is paid to, with everything the sheet asks for that the trip knows. */
    private function supplier(): string
    {
        $fee = $this->trip->conferenceFee;

        return collect([
            $fee->organiser_name,
            $fee->organiser_address,
            filled($fee->ico) ? 'IČO: '.$fee->ico : null,
            filled((string) $fee->iban) ? 'IBAN: '.$fee->iban : null,
        ])->filter(fn ($part) => filled($part))->join(', ');
    }

    /** Empty for the placeholder grantee of SPP symbols whose grantee is filled in by hand. */
    private function grantee(): string
    {
        $grantee = $this->trip->sppSymbol?->granteeUser;

        return $grantee === null || $grantee->id === config('cesty.spp_symbol_without_grantee_user_id')
            ? '' : $grantee->nameWithDegrees();
    }
}
