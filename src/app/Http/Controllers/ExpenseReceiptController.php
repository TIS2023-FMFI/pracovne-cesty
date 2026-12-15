<?php

namespace App\Http\Controllers;

use App\Enums\ReceiptKind;
use App\Http\Requests\Receipts\StoreExpenseReceiptsRequest;
use App\Models\BusinessTrip;
use App\Models\ExpenseReceipt;
use App\Services\ExpenseReceiptStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Expense receipts (release 1.8). A receipt is uploaded as soon as the traveller chooses it, on its own and
 * without the trip form (Peter, 23. 11.): files add up one by one, a wrong one can be removed while the report
 * is not filed, and the state of the trip does not change. Routes bind a receipt through its trip.
 */
class ExpenseReceiptController extends Controller
{
    public const MAX_RECEIPTS_PER_KIND = 10;

    public function __construct(private readonly ExpenseReceiptStore $store) {}

    public function store(StoreExpenseReceiptsRequest $request, BusinessTrip $trip): JsonResponse
    {
        $kind = $request->kind();
        Gate::authorize($kind->managingAbility(), $trip);

        $added = [];
        try {
            DB::transaction(function () use ($trip, $kind, $request, &$added) {
                $added = $this->store->add($trip, [$kind->value => $request->uploadedFiles()], Auth::user());
            });
        } catch (Throwable $e) {
            $this->store->discardFiles($added);
            throw $e;
        }

        return response()->json(['receipts' => self::listOf($trip, $kind)], Response::HTTP_CREATED);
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

    public function destroy(Request $request, BusinessTrip $trip, ExpenseReceipt $receipt): RedirectResponse|HttpResponse
    {
        Gate::authorize($receipt->kind->managingAbility(), $trip);
        $this->store->remove($receipt);

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('trip.edit', $trip)->with('message', 'Doklad „'.$receipt->original_name.'“ bol odstránený.');
    }

    /**
     * The receipts of one kind as the trip page lists them.
     *
     * @return list<array{id: int, name: string, url: string, deleteUrl: string}>
     */
    public static function listOf(BusinessTrip $trip, ReceiptKind $kind): array
    {
        return $trip->receipts()->where('kind', $kind)->get()
            ->map(fn (ExpenseReceipt $receipt) => [
                'id' => $receipt->id,
                'name' => $receipt->original_name,
                'url' => route('trip.receipt', [$trip, $receipt]),
                'deleteUrl' => route('trip.receipt.delete', [$trip, $receipt]),
            ])->all();
    }

    private static function archiveName(BusinessTrip $trip): string
    {
        $identifier = $trip->sofia_id ? str_replace(['/', '\\'], '-', $trip->sofia_id) : (string) $trip->id;

        return 'doklady-'.$identifier.'.zip';
    }
}
