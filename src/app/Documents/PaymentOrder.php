<?php

namespace App\Documents;

use App\Enums\DocumentType;

/** The secretariat's Excel workbook (1.6.3), no longer a TeX one. */
final class PaymentOrder extends FilledFeeDocument
{
    protected function template(): FillableTemplate
    {
        return SpreadsheetTemplate::named(DocumentType::PAYMENT_ORDER->fileName());
    }

    protected function values(): array
    {
        return PaymentOrderContent::of($this->trip, $this->settings)->values();
    }
}
