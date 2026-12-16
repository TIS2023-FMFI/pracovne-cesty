@use('App\Rules\AllowedAttachment')
@php
    $limitKilobytes = AllowedAttachment::MAX_KILOBYTES;
    $accept = collect(AllowedAttachment::EXTENSIONS)->map(fn ($e) => '.'.$e)->implode(',');
    $tooLargeMessage = __('Príloha nemôže mať viac ako :max MB.', ['max' => intdiv($limitKilobytes, 1024)]);
@endphp
{{-- New trip: the file is sent with the form. Until then it is listed like a receipt and can be removed. --}}
<div class="form-group" x-data="{ chosen: '', tooLarge: false }">
    <label class="small text-muted mb-1" for="upload_name">{{ __('Vložte pozvánku, plagát alebo iný súbor') }}</label>
    <ul class="list-unstyled small mb-1" x-show="chosen !== ''" x-cloak>
        <li class="d-flex align-items-center mb-1">
            <i class="fa fa-paperclip mr-2" aria-hidden="true"></i>
            <span x-text="chosen"></span>
            <button type="button" class="btn btn-link btn-sm text-danger p-0 ml-2" data-attachment-remove
                    x-bind:aria-label="{{ Js::from(__('Odstrániť súbor')) }} + ' ' + chosen"
                    x-on:click="$refs.file.value = ''; chosen = ''">{{ __('Odstrániť') }}</button>
        </li>
    </ul>
    <input type="file" class="form-control-file @error('upload_name') is-invalid @enderror" id="upload_name" name="upload_name"
           accept="{{ $accept }}" data-max-bytes="{{ $limitKilobytes * 1024 }}" x-ref="file" x-show="chosen === ''"
           x-on:change="tooLarge = $el.files.length > 0 && $el.files[0].size > Number($el.dataset.maxBytes); if (tooLarge) $el.value = ''; chosen = $el.files[0]?.name ?? ''">
    @error('upload_name')
        <p class="invalid-feedback d-block mb-0">{{ $message }}</p>
    @enderror
    <p class="small text-danger mb-0" x-show="tooLarge" x-cloak>{{ $tooLargeMessage }}</p>
    <small class="form-text text-muted">{{ __('Najviac :max MB; PDF, obrázok, dokument, tabuľka alebo e-mail.', ['max' => intdiv($limitKilobytes, 1024)]) }}</small>
</div>
