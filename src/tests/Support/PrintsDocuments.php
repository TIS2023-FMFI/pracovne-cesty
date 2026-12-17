<?php

namespace Tests\Support;

use App\Enums\DocumentType;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/** Prints a document of a trip the way the trip page does: an official one is made and then downloaded. */
trait PrintsDocuments
{
    /** The file, or the refusal when the document cannot be made. */
    protected function printed(BusinessTrip $trip, DocumentType $document, ?User $by = null): TestResponse
    {
        Storage::fake('uploads');
        $this->actingAs($by ?? $trip->user);
        if (! $document->isKept()) {
            return $this->get(route('trip.form', $trip));
        }

        $made = $this->post(route('trip.documents.issue', $trip), ['fileType' => $document->value]);

        return $made->isRedirect()
            ? $this->get(route('trip.documents.download', [$trip, $trip->issuedDocuments()->firstOrFail()]))
            : $made;
    }
}
