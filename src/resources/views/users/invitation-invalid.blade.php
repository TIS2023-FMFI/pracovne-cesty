<x-layout>
    <x-content-box :title="__('Pozvánka neplatí')">
        <p>{{ __('Pozvánka už bola použitá alebo jej platnosť vypršala. Ak už máte účet, prihláste sa. Inak požiadajte sekretariát o novú pozvánku.') }}</p>
        <a href="{{ route('homepage') }}" class="btn btn-primary">{{ __('Na úvodnú stránku') }}</a>
    </x-content-box>
</x-layout>
