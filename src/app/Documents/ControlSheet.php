<?php

namespace App\Documents;

use App\Enums\DocumentType;

/** The secretariat's Word template (1.6.6), no longer a TeX one. */
final class ControlSheet extends FilledFeeDocument
{
    protected function template(): FillableTemplate
    {
        return WordTemplate::named(DocumentType::CONTROL_SHEET->fileName());
    }

    protected function values(): array
    {
        return ControlSheetContent::of($this->trip, $this->settings)->values();
    }
}
