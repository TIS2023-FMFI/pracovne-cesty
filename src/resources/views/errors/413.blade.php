<x-layout>
    <x-content-box :title="__('Súbory sú príliš veľké')">
        <p>{{ __('Odoslané súbory sú príliš veľké. Príloha môže mať najviac :max MB. Vráťte sa späť, vyberte menší súbor alebo prílohu vynechajte a formulár odošlite znova.', ['max' => intdiv(\App\Rules\AllowedAttachment::MAX_KILOBYTES, 1024)]) }}</p>
        <a href="{{ url()->previous() }}" class="btn btn-primary">{{ __('Späť') }}</a>
    </x-content-box>
</x-layout>
