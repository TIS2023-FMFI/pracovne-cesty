<?php

namespace App\Documents;

use App\Enums\DocumentType;
use App\Support\SlovakDate;

/** All data of a trip (1.6.4), printable in every state. */
final class TripForm extends LatexDocument
{
    protected function type(): DocumentType
    {
        return DocumentType::TRIP_FORM;
    }

    protected function values(): array
    {
        $content = TripFormContent::of($this->trip, $this->settings);

        return [
            'sections' => $content->sections(),
            'longTexts' => $content->longTexts(),
            'printedAt' => SlovakDate::dateTime(now()),
        ];
    }
}
