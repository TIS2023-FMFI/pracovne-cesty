@use('App\Http\Controllers\BusinessTripController')
@props(['trip', 'kind', 'columns'])
@php
    $receipts = $trip->receipts->where('kind', $kind);
    $canManage = Auth::user()->can('manageReceipts', $trip);
    $inputName = BusinessTripController::RECEIPTS.'['.$kind->value.'][]';
    $errorKey = BusinessTripController::RECEIPTS.'.'.$kind->value;
    $error = $errors->first($errorKey) ?: $errors->first($errorKey.'.*');
@endphp

@if($receipts->isNotEmpty() || $canManage)
<tr class="border-top-0">
    <td colspan="{{ $columns }}" class="pt-0">
        @foreach($receipts as $receipt)
            <div class="d-flex align-items-center small mb-1">
                <i class="fa fa-paperclip mr-2" aria-hidden="true"></i>
                <a href="{{ route('trip.receipt', [$trip, $receipt]) }}">{{ $receipt->original_name }}</a>
                @if($canManage)
                    {{-- belongs to its own form below the main form (forms cannot be nested) --}}
                    <button type="submit" form="receipt-delete-{{ $receipt->id }}" class="btn btn-link btn-sm text-danger p-0 ml-2"
                            aria-label="Odstrániť doklad {{ $receipt->original_name }}">Odstrániť</button>
                @endif
            </div>
        @endforeach
        @if($canManage)
            <label class="small text-muted mb-1" for="receipts-{{ $kind->value }}">Doklady ({{ mb_strtolower($kind->inSlovak()) }})</label>
            <input type="file" class="form-control-file @if($error) is-invalid @endif" id="receipts-{{ $kind->value }}"
                   name="{{ $inputName }}" multiple
                   accept="{{ collect(BusinessTripController::ATTACHMENT_EXTENSIONS)->map(fn ($e) => '.'.$e)->implode(',') }}">
            @if($error)
                <p class="invalid-feedback d-block">{{ $error }}</p>
            @endif
        @endif
    </td>
</tr>
@endif
