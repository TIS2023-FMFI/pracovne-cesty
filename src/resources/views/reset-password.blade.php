<x-layout>
    <x-content-box :title="__('Zmena hesla')">
        <form action="{{ route('password.update') }}" method="POST">
            @csrf
            <x-content-section>
                <div class="form-row">
                    <div class="col">
                        <x-simple-input type="password" name="password" :label="__('Nové heslo')"/>
                    </div>
                    <div class="col">
                        <x-simple-input type="password" name="password_confirmation" :label="__('Zopakovať heslo')"/>
                    </div>
                </div>
                <x-simple-input name="token" :value="$token" hidden/>
                <x-simple-input name="email" :value="request()->get('email')" hidden/>
            </x-content-section>
            <div class="d-flex justify-content-end">
                <x-button>{{ __('Zmeniť heslo') }}</x-button>
            </div>
        </form>
    </x-content-box>
</x-layout>
