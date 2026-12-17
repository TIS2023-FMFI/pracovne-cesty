<x-modal :title="__('Poslať pozvánky')" name="add-users">
    <form action="{{ route('user.invite') }}" method="POST">
        @csrf
        <x-content-section>
            <p>{{ __('Môžete zadať ľubovoľný počet emailových adries') }} <b>{{ __('oddelených bodkočiarkami') }}</b>.</p>
            <p>{{ __('Na tieto emailové adresy bude odoslaný link, pomocou ktorého sa pozvaní používatelia môžu do Pracovných ciest zaregistrovať.') }}</p>
            <x-textarea name="email" :label="__('Emailové adresy')"></x-textarea>
        </x-content-section>
        <div class="d-flex justify-content-end">
            <x-button>{{ __('Pridať') }}</x-button>
        </div>
    </form>
</x-modal>
