@props(['user'])
<x-modal title="Deaktivovať účet" name="deactivate-user">
    <form action="{{ route('people.deactivate', $user) }}" method="POST">
        @csrf
        @method('PUT')
        <x-content-section>
            <p>Naozaj chcete deaktivovať účet <b>{{ $user->fullName() }}</b>?</p>
        </x-content-section>
        <div class="d-flex justify-content-end">
            <x-button>Deaktivovať</x-button>
        </div>
    </form>
</x-modal>
