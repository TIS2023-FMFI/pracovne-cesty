<?php

namespace App\Http\Controllers\Trips;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\BusinessTrip;
use App\Support\DocumentSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Prints a document of the trip: ?fileType=<DocumentType>. A trip without such a document gets 403, a document
 * that fails to come out 500 with a message, both as JSON.
 */
class TripDocumentController extends Controller
{
    private const DOCUMENT_TYPE_PARAMETER = 'fileType';

    private const PRINTING_FAILED_MESSAGE = 'Dokument sa nepodarilo vytvoriť.';

    /** Identifiers look like 2026/0457: characters not allowed in a file name become dashes. */
    private const FILE_NAME_SEPARATORS = ['/', '\\'];

    private const FILE_NAME_REPLACEMENT = '-';

    public function show(BusinessTrip $trip, Request $request): BinaryFileResponse|JsonResponse
    {
        $type = $this->requestedType($request);
        $document = $type->documentFor($trip, DocumentSettings::current());

        $refusal = $document->refusal();
        if ($refusal !== null) {
            return response()->json(['error' => $refusal], Response::HTTP_FORBIDDEN);
        }

        try {
            return $document->download($this->fileName($trip, $type, $document->extension()));
        } catch (Throwable $e) {
            Log::error('Printing a document failed', ['exception' => $e, 'trip_id' => $trip->id]);

            return response()->json(['error' => self::PRINTING_FAILED_MESSAGE], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /** A missing, non-numeric or unknown kind of document is not found. */
    private function requestedType(Request $request): DocumentType
    {
        $value = filter_var($request->query(self::DOCUMENT_TYPE_PARAMETER), FILTER_VALIDATE_INT);
        $type = $value === false ? null : DocumentType::tryFrom($value);

        abort_if($type === null, Response::HTTP_NOT_FOUND);

        return $type;
    }

    private function fileName(BusinessTrip $trip, DocumentType $type, string $extension): string
    {
        $name = "{$trip->sofia_id}_{$trip->user->last_name}_{$type->fileName()}.{$extension}";

        return str_replace(self::FILE_NAME_SEPARATORS, self::FILE_NAME_REPLACEMENT, $name);
    }
}
