@props(['user'])
<x-modal title="Aktivovať účet" name="activate-user">
    <form action="{{ route('people.activate', $user) }}" method="POST">
        @csrf
        @method('PUT')
        <x-content-section>
            <p>Naozaj chcete aktivovať účet <b>{{ $user->fullName() }}</b>?</p>
        </x-content-section>
        <div class="d-flex justify-content-end">
            <x-button>Aktivovať</x-button>
        </div>
    </form>
</x-modal>
