<?php

namespace App\Documents;

use App\Support\PrintableText;

/**
 * What the payment order template (resources/templates/platobny_prikaz.xlsx, task 1.6.3) gets for its marks:
 * the parts that were red in the secretariat's sample, plus the header from the document settings.
 */
final class PaymentOrderContent extends PrepaidFeeDocument
{
    private const SUBJECT = 'Úhrada vložného';

    public function values(): array
    {
        $fee = $this->trip->conferenceFee;
        $amount = $this->feeAmount();

        return PrintableText::cleanAll($this->sharedValues() + [
            'hlavicka' => $this->header(),
            'univerzita' => $this->settings->value('university_name'),
            'utvar' => $this->settings->value('organisational_unit'),
            'predmet' => self::SUBJECT,
            'suma' => $amount->forPaymentOrder(),
            'suma_slovom' => $amount->inWords(),
            'prijemca' => (string) $fee->organiser_name,
            'adresa_prijemcu' => (string) $fee->organiser_address,
            'iban' => (string) $fee->iban,     // without spaces, as everywhere since 1.3.21
            'sprava' => $this->trip->user->nameWithDegrees(),
        ]);
    }

    /** "Univerzita Komenského v Bratislave \nRektorát/Fakulta …, Mlynská dolina, 842 48 Bratislava" */
    private function header(): string
    {
        return $this->settings->value('university_name')." \nRektorát/".$this->settings->value('faculty_name').', '
            .$this->settings->value('address_street').', '.$this->settings->value('address_city');
    }
}
