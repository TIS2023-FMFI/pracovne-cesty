<x-layout>
    <x-content-box title="Súbory sú príliš veľké">
        <p>Odoslané súbory sú príliš veľké. Príloha môže mať najviac {{ intdiv(\App\Http\Controllers\BusinessTripController::ATTACHMENT_MAX_KILOBYTES, 1024) }} MB. Vráťte sa späť, vyberte menší súbor alebo prílohu vynechajte a formulár odošlite znova.</p>
        <a href="{{ url()->previous() }}" class="btn btn-primary">Späť</a>
    </x-content-box>
</x-layout>
