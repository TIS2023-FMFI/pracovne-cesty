<x-modal :title="__('Zabudnuté heslo')" name="forgot-password">
    <form action="{{ route('password.email') }}" method="POST">
        @csrf
        <x-content-section>
            <x-slot:description>
                <p>{{ __('Zabudli ste heslo?') }}</p>
                <p>{{ __('Zadajte svoj email, bude Vám zaslaný link, kde si môžete nastaviť nové heslo.') }}</p>
            </x-slot:description>
            <x-simple-input name="email" :label="__('Emailová adresa')"></x-simple-input>
        </x-content-section>
        <div class="d-flex justify-content-end">
            <x-button>{{ __('Odoslať') }}</x-button>
        </div>
    </form>
</x-modal>
