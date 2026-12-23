@use('App\Rules\AllowedAttachment')
@use('App\Support\PublicAddress')
@props(['trip'])
@php
    $limitKilobytes = AllowedAttachment::MAX_KILOBYTES;
    $accept = collect(AllowedAttachment::EXTENSIONS)->map(fn ($e) => '.'.$e)->implode(',');
    $limitMegabytes = intdiv($limitKilobytes, 1024);
    $replaceLabel = __('Nahrať nový súbor (nahradí doterajší)');
@endphp
{{-- Looks like the receipts; the input has no name, so the trip form never sends the file (public/js/trip-attachment.js) --}}
<div @can('replaceAttachment', $trip)
     data-attachment-url="{{ PublicAddress::of(route('trip.attachment.replace', $trip)) }}"
     data-max-bytes="{{ $limitKilobytes * 1024 }}"
     data-too-large="{{ __('Príloha nemôže mať viac ako :max MB.', ['max' => $limitMegabytes]) }}"
     data-replace-label="{{ $replaceLabel }}"
     @endcan>
    <ul class="list-unstyled small mb-1" data-attachment-list>
        <li class="d-flex align-items-center mb-1">
            @if($trip->hasAttachment())
                <i class="fa fa-paperclip mr-2" aria-hidden="true"></i>
                <a href="{{ route('trip.attachment', $trip) }}">{{ $trip->attachmentLabel() }}</a>
            @else
                <span class="text-muted">{{ __('Žiadny súbor nebol nahraný') }}</span>
            @endif
        </li>
    </ul>
    @can('replaceAttachment', $trip)
        <label class="small text-muted mb-1" for="trip-attachment" data-attachment-label>{{ $trip->hasAttachment() ? $replaceLabel : __('Pridať súbor') }}</label>
        <input type="file" class="form-control-file" id="trip-attachment" accept="{{ $accept }}" data-attachment-input>
        <small class="form-text text-muted">{{ __('Najviac :max MB; PDF, obrázok, dokument, tabuľka alebo e-mail.', ['max' => $limitMegabytes]) }}</small>
        <p class="small text-muted mb-0 d-none" data-attachment-status role="status"></p>
        <p class="invalid-feedback d-block mb-0" data-attachment-error role="alert"></p>
        <script type="module" src="{{ asset('js/trip-attachment.js') }}"></script>
    @endcan
</div>
