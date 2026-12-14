@use('App\Http\Controllers\ExpenseReceiptController')
@props(['trip', 'kind', 'columns'])
{{-- The receipts of one expense, as a row under that expense in the report table --}}
@if(ExpenseReceiptController::listOf($trip, $kind) !== [] || Auth::user()->can($kind->managingAbility(), $trip))
<tr class="border-top-0">
    <td colspan="{{ $columns }}" class="pt-0">
        <x-receipt-files :trip="$trip" :kind="$kind"/>
    </td>
</tr>
@endif
