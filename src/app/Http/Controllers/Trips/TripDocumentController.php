<?php

namespace App\Http\Controllers\Trips;

use App\Enums\DocumentType;
use App\Enums\Language;
use App\Http\Controllers\Controller;
use App\Models\BusinessTrip;
use App\Models\IssuedDocument;
use App\Services\DocumentArchive;
use App\Support\DocumentSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The documents of a trip: the official ones are made once and kept, the trip form is printed from the current
 * data every time and never kept.
 */
class TripDocumentController extends Controller
{
    /** Flashed with the id of the document just made: the trip page starts its download. */
    public const ISSUED_FLASH = 'issued_document';

    private const DOCUMENT_TYPE_PARAMETER = 'fileType';

    private const PRINTING_FAILED_MESSAGE = 'Dokument sa nepodarilo vytvoriť. Skúste to znova; ak to nepomôže, obráťte sa na správcu.';

    private const DOCUMENTS_ON_THE_PAGE = '#dokumenty';

    public function __construct(private readonly DocumentArchive $archive) {}

    /** Makes the document ?fileType=<DocumentType> and keeps it with the trip; 403 when the trip has no such document. */
    public function issue(BusinessTrip $trip, Request $request): RedirectResponse
    {
        $type = $this->requestedType($request);
        $settings = DocumentSettings::current();
        abort_unless(in_array($type, DocumentType::offeredFor($trip, $settings), true), Response::HTTP_FORBIDDEN);

        try {
            $issued = $this->archive->issue($trip, $type, $type->documentFor($trip, $settings), $request->user());
        } catch (Throwable $e) {
            return $this->reportFailure($trip, $e);
        }

        return $this->backToDocuments($trip)->with(self::ISSUED_FLASH, $issued->id);
    }

    /** The very file that was made then. */
    public function download(BusinessTrip $trip, IssuedDocument $issuedDocument): BinaryFileResponse
    {
        abort_unless($this->archive->exists($issuedDocument), Response::HTTP_NOT_FOUND);

        return response()->download($this->archive->absolutePath($issuedDocument), $issuedDocument->file_name, [
            'Content-Type' => $issuedDocument->content_type,
        ]);
    }

    public function tripForm(BusinessTrip $trip): BinaryFileResponse|RedirectResponse
    {
        try {
            $file = Language::SLOVAK->during(DocumentType::TRIP_FORM->documentFor($trip, DocumentSettings::current())->produce(...));
        } catch (Throwable $e) {
            return $this->reportFailure($trip, $e);
        }

        return response()->download($file->path, DocumentType::TRIP_FORM->downloadNameFor($trip, $file->extension), [
            'Content-Type' => $file->contentType,
        ])->deleteFileAfterSend();
    }

    /** A missing, non-numeric or unknown kind of document is not found, nor is one that is never kept. */
    private function requestedType(Request $request): DocumentType
    {
        $value = filter_var($request->input(self::DOCUMENT_TYPE_PARAMETER), FILTER_VALIDATE_INT);
        $type = $value === false ? null : DocumentType::tryFrom($value);

        abort_if($type === null || ! $type->isKept(), Response::HTTP_NOT_FOUND);

        return $type;
    }

    private function reportFailure(BusinessTrip $trip, Throwable $e): RedirectResponse
    {
        Log::error('Printing a document failed', ['exception' => $e, 'trip_id' => $trip->id]);

        return $this->backToDocuments($trip)->with('warning', __(self::PRINTING_FAILED_MESSAGE));
    }

    private function backToDocuments(BusinessTrip $trip): RedirectResponse
    {
        return redirect()->to(route('trip.edit', $trip).self::DOCUMENTS_ON_THE_PAGE);
    }
}
