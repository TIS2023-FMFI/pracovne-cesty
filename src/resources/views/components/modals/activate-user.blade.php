@php
    use App\Models\User;

    $selectedUserId = request()->query('user');
    $selectedUser = $selectedUserId ? User::find($selectedUserId) : null;
    $selectedUserName = $selectedUser ? $selectedUser->first_name.' '.$selectedUser->last_name : '';
@endphp
<x-modal title="Aktivovať účet" name="activate-user">
    <form action="{{ route('user.activate') }}" method="POST">
        @csrf
        <x-content-section>
            <p>Naozaj chcete aktivovať účet <b>{{$selectedUserName}}</b>?</p>
            <input type="hidden" name="user" value="{{ request('user') }}">
            <input type="hidden" name="sort" value="{{ request('sort') }}">
            <input type="hidden" name="inactive" value="{{ request('inactive') }}">
        </x-content-section>
        <div class="d-flex justify-content-end">
            <x-button>Aktivovať</x-button>
        </div>
    </form>
</x-modal>
