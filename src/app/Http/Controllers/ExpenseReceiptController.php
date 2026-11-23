<?php

namespace App\Http\Controllers;

use App\Models\BusinessTrip;
use App\Models\ExpenseReceipt;
use App\Services\ExpenseReceiptStore;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloading and removing expense receipts (release 1.8). They are added with the trip form
 * (BusinessTripController::update), so that the report and its receipts are saved in one go.
 * Routes bind the receipt through its trip, so a receipt of another trip is not found.
 */
class ExpenseReceiptController extends Controller
{
    public function __construct(private readonly ExpenseReceiptStore $store)
    {
    }

    public function download(BusinessTrip $trip, ExpenseReceipt $receipt): BinaryFileResponse
    {
        abort_unless($this->store->exists($receipt), Response::HTTP_NOT_FOUND);

        return response()->download($this->store->absolutePath($receipt), $receipt->original_name);
    }

    public function downloadAll(BusinessTrip $trip): BinaryFileResponse
    {
        $zipPath = $this->store->zipOf($trip);
        abort_if($zipPath === null, Response::HTTP_NOT_FOUND);

        return response()->download($zipPath, self::archiveName($trip))->deleteFileAfterSend();
    }

    public function destroy(BusinessTrip $trip, ExpenseReceipt $receipt): RedirectResponse
    {
        $this->store->remove($receipt);

        return redirect()->route('trip.edit', $trip)->with('message', 'Doklad „'.$receipt->original_name.'“ bol odstránený.');
    }

    private static function archiveName(BusinessTrip $trip): string
    {
        $identifier = $trip->sofia_id ? str_replace(['/', '\\'], '-', $trip->sofia_id) : (string) $trip->id;

        return 'doklady-'.$identifier.'.zip';
    }
}
