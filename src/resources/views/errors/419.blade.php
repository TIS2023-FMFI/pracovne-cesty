<x-layout>
    <x-content-box :title="__('Platnosť stránky vypršala')">
        <p>{{ __('Stránka bola otvorená príliš dlho a z bezpečnostných dôvodov vypršala. Vráťte sa späť, a ak Vás stránka odhlásila, prihláste sa. Rozpísané údaje Vám formulár ponúkne obnoviť, prílohu treba vybrať znova.') }}</p>
        <a href="{{ url()->previous() }}" class="btn btn-primary">{{ __('Späť') }}</a>
    </x-content-box>
</x-layout>
