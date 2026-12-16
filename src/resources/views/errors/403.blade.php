<x-layout>
    <x-content-box :title="__('Nemáte prístup')">
        <p>{{ __('Na túto stránku nemáte prístup. Ak ho potrebujete, obráťte sa na sekretariát.') }}</p>
        <a href="{{ route('homepage') }}" class="btn btn-primary">{{ __('Na úvodnú stránku') }}</a>
    </x-content-box>
</x-layout>
