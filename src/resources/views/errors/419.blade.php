<x-layout>
    <x-content-box title="Platnosť stránky vypršala">
        <p>Stránka bola otvorená príliš dlho a z bezpečnostných dôvodov vypršala. Vráťte sa späť, obnovte stránku a odošlite formulár znova; text si predtým skopírujte.</p>
        <a href="{{ url()->previous() }}" class="btn btn-primary">Späť</a>
    </x-content-box>
</x-layout>
