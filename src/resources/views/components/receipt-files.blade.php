@use('App\Rules\AllowedAttachment')
@use('App\Support\PublicAddress')
@use('App\ViewModels\ReceiptList')
@props(['trip', 'kind'])
@php
    $receipts = ReceiptList::of($trip, $kind);
    $canManage = Auth::user()->can($kind->managingAbility(), $trip);
    $accept = collect(AllowedAttachment::EXTENSIONS)->map(fn ($e) => '.'.$e)->implode(',');
    $limitKilobytes = AllowedAttachment::MAX_KILOBYTES;
@endphp

@if($receipts !== [] || $canManage)
{{-- A receipt is uploaded as soon as it is chosen (public/js/expense-receipts.js); the input has no name,
     so the trip form never sends it and saving the report does not touch the receipts --}}
<div data-expense-receipts
     data-upload-url="{{ PublicAddress::of(route('trip.receipts.store', $trip)) }}"
     data-kind="{{ $kind->value }}"
     data-max-bytes="{{ $limitKilobytes * 1024 }}"
     data-too-large="{{ __('Doklad môže mať najviac :max MB.', ['max' => intdiv($limitKilobytes, 1024)]) }}"
     data-can-manage="{{ $canManage ? '1' : '0' }}">
    <ul class="list-unstyled small mb-1" data-receipt-list>
        @foreach($receipts as $receipt)
            <li class="d-flex align-items-center mb-1" data-receipt>
                <i class="fa fa-paperclip mr-2" aria-hidden="true"></i>
                <a href="{{ $receipt['url'] }}">{{ $receipt['name'] }}</a>
                @if($canManage)
                    <button type="button" class="btn btn-link btn-sm text-danger p-0 ml-2"
                            data-delete-url="{{ $receipt['deleteUrl'] }}"
                            aria-label="{{ __('Odstrániť doklad :name', ['name' => $receipt['name']]) }}">{{ __('Odstrániť') }}</button>
                @endif
            </li>
        @endforeach
    </ul>
    @if($canManage)
        <label class="small text-muted mb-1" for="receipts-{{ $kind->value }}">{{ __('Pridať doklad') }}</label>
        <input type="file" class="form-control-file" id="receipts-{{ $kind->value }}" multiple
               accept="{{ $accept }}" data-receipt-input>
        <p class="small text-muted mb-0 d-none" data-receipt-status role="status"></p>
        <p class="invalid-feedback d-block mb-0" data-receipt-error role="alert"></p>
    @endif
</div>
@once
    <script type="module" src="{{ asset('js/expense-receipts.js') }}"></script>
@endonce
@endif
