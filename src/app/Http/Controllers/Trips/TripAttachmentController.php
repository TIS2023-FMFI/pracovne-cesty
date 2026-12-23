<?php

namespace App\Http\Controllers\Trips;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trips\ReplaceTripAttachmentRequest;
use App\Models\BusinessTrip;
use App\Services\TripWorkflow;
use App\Support\PublicAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The attachment of a trip (an invitation, a programme...): downloading it, and replacing it on its own (#205).
 */
class TripAttachmentController extends Controller
{
    public function __construct(private readonly TripWorkflow $workflow) {}

    public function show(BusinessTrip $trip): StreamedResponse
    {
        $disk = Storage::disk(BusinessTrip::ATTACHMENTS_DISK);
        if (! $trip->upload_name || $disk->missing($trip->upload_name)) {
            abort(404, 'File not found');
        }

        return $disk->download($trip->upload_name, $trip->upload_original_name);
    }

    public function replace(ReplaceTripAttachmentRequest $request, BusinessTrip $trip): JsonResponse
    {
        $this->workflow->replaceAttachment($trip, $request->attachment());

        return response()->json(['url' => PublicAddress::of(route('trip.attachment', $trip)), 'name' => $trip->attachmentLabel()]);
    }
}
