@props(['label' => 'Vložte pozvánku, plagát alebo iný súbor...', 'form' => null])
@php
    $limitKilobytes = \App\Http\Controllers\BusinessTripController::ATTACHMENT_MAX_KILOBYTES;
    $accept = collect(\App\Http\Controllers\BusinessTripController::ATTACHMENT_EXTENSIONS)->map(fn ($e) => '.'.$e)->implode(',');
    $tooLargeMessage = 'Príloha nemôže mať viac ako '.intdiv($limitKilobytes, 1024).' MB.';
@endphp
<div x-data="{ tooLarge: false }">
    <x-simple-input name="upload_name" type="file" :label="$label"
                    accept="{{ $accept }}"
                    data-max-bytes="{{ $limitKilobytes * 1024 }}"
                    x-on:change="tooLarge = $el.files.length > 0 && $el.files[0].size > Number($el.dataset.maxBytes); if (tooLarge) $el.value = ''"
                    :form="$form"/>
    <p class="text-danger" x-show="tooLarge" x-cloak>{{ $tooLargeMessage }}</p>
    <small class="form-text text-muted">Najviac {{ intdiv($limitKilobytes, 1024) }} MB; PDF, obrázok, dokument, tabuľka alebo e-mail.</small>
</div>
