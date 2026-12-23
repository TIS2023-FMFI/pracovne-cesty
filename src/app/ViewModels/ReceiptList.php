<?php

namespace App\ViewModels;

use App\Enums\ReceiptKind;
use App\Models\BusinessTrip;
use App\Models\ExpenseReceipt;
use App\Support\PublicAddress;

/**
 * The receipts of one kind as the trip page lists them, and as the upload answers with them (View Model).
 * Reads the trip's loaded receipts, so the page asks the database once for all kinds.
 */
final class ReceiptList
{
    /** @return list<array{id: int, name: string, url: string, deleteUrl: string}> */
    public static function of(BusinessTrip $trip, ReceiptKind $kind): array
    {
        return $trip->receipts->where('kind', $kind)
            ->map(fn (ExpenseReceipt $receipt) => [
                'id' => $receipt->id,
                'name' => $receipt->original_name,
                'url' => PublicAddress::of(route('trip.receipt', [$trip, $receipt])),
                'deleteUrl' => PublicAddress::of(route('trip.receipt.delete', [$trip, $receipt])),
            ])->values()->all();
    }
}
