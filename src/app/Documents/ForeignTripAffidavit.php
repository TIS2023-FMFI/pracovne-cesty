<?php

namespace App\Documents;

use App\Enums\DocumentType;
use App\Enums\TripType;

/** The traveller's affidavit for a trip abroad. */
final class ForeignTripAffidavit extends LatexDocument
{
    protected function type(): DocumentType
    {
        return DocumentType::FOREIGN_TRIP_AFFIDAVIT;
    }

    public function refusal(): ?string
    {
        return $this->trip->type !== TripType::FOREIGN ? 'Document not applicable for domestic trips.' : null;
    }

    protected function values(): array
    {
        return [
            'orderNumber' => $this->trip->sofia_id,
            'tripDuration' => $this->trip->datetime_start->format('d.m.Y').' -- '.$this->trip->datetime_end->format('d.m.Y'),
            'address' => $this->trip->place.', '.$this->trip->country->name,
            'name' => $this->trip->user->nameWithDegrees(),
        ];
    }
}
