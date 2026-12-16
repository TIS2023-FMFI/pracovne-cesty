@php
use App\Enums\UserType;
@endphp

<x-layout>
    <x-content-box :title="__('Registrácia')">
        <form action="{{ route('user.register-submit') }}" method="POST">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <x-content-section>
                <div class="form-row">
                    <div class="col">
                        <x-simple-input name="first_name" :label="__('Meno:')"></x-simple-input>
                    </div>
                    <div class="col">
                        <x-simple-input name="last_name" :label="__('Priezvisko:')"></x-simple-input>
                    </div>
                </div>
                <x-simple-input name="email" :label="__('E-mail:')" :value="$email" :readonly="true"></x-simple-input>
                <div class="form-row">
                    <div class="col">
                        <x-simple-input name="username" :label="__('Prihlasovacie meno:')"></x-simple-input>
                    </div>
                    <div class="col">
                        <x-simple-input type="password" name="password" :label="__('Heslo:')"></x-simple-input>
                    </div>
                </div>
                <div class="form-row">
                    <div class="col">
                        <x-simple-input type="password" name="password_confirmation" :label="__('Zopakovať heslo:')"></x-simple-input>
                    </div>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="user_types" id="type1" value="{{UserType::EXTERN->value}}">
                    <label class="form-check-label" for="type1">{{ __('Externista') }}</label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="user_types" id="type2" value="{{UserType::STUDENT->value}}">
                    <label class="form-check-label" for="type2">{{ __('Študent') }}</label>
                </div>
            </x-content-section>
            <div class="d-flex justify-content-end">
                <x-button>{{ __('Zaregistrovať sa') }}</x-button>
            </div>
        </form>
    </x-content-box>
</x-layout>
