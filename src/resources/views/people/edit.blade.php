@use('App\Enums\Permission')
@use('App\Enums\Role')
@use('App\Enums\UserType')

<x-layout>
    <a href="{{ route('people.index') }}" class="btn btn-sm btn-outline-secondary mb-2">{{ __('Späť na zoznam ľudí') }}</a>

    <x-content-box title="{{ $person->fullName() }}">
        <p>
            <span class="badge badge-pill {{ $person->isActive() ? 'badge-success' : 'badge-secondary' }}">{{ $person->isActive() ? __('Aktívny účet') : __('Deaktivovaný účet') }}</span>
            {{ __('Prihlasovacie meno') }}: <b>{{ $person->username }}</b>@if(filled($person->personal_id)), {{ __('osobné číslo') }}: <b>{{ $person->personal_id }}</b>@endif.
            <a href="{{ route('homepage', ['user' => $person->id, 'year' => 'all']) }}">{{ __('Cesty tohto človeka') }}</a>
        </p>

        <form method="POST" action="{{ route('people.update', $person) }}" x-data="{ type: '{{ old('user_type', $person->user_type->value) }}' }">
            @csrf
            @method('PUT')

            <x-content-section :title="__('Osobné údaje')">
                @if($isKeptByPritomnost)
                    <p class="small text-muted">{{ __('Meno a e-mail sa preberajú z Prítomnosti a menia sa tam.') }}</p>
                @endif
                <x-personal-data-fields :person="$person" :is-kept-by-pritomnost="$isKeptByPritomnost"/>
                <div class="form-row mt-3">
                    <div class="col-md-8 col-12"><x-simple-input name="email" type="email" :label="__('E-mail')" :value="$person->email" :disabled="$isKeptByPritomnost"/></div>
                </div>
            </x-content-section>

            <x-content-section :title="__('Typ cestujúceho')">
                <div class="form-row">
                    <div class="col-md-4 col-12">
                        <label for="user_type">{{ __('Typ') }}</label>
                        <select class="custom-select @error('user_type') is-invalid @enderror" name="user_type" id="user_type" x-model="type">
                            @foreach(UserType::cases() as $type)
                                <option value="{{ $type->value }}" @selected(old('user_type', $person->user_type->value) == $type->value)>{{ $type->label() }}</option>
                            @endforeach
                        </select>
                        @error('user_type')<p class="invalid-feedback">{{ $message }}</p>@enderror
                    </div>
                    <div class="col-md-8 col-12" x-show="type !== '{{ UserType::EMPLOYEE->value }}'">
                        <x-simple-input name="personal_id_dochadzka" :label="__('Osobné číslo v Dochádzke (prázdne, ak v Dochádzke nie je)')" :value="$person->personal_id_dochadzka ?? ($person->user_type === UserType::EMPLOYEE ? $person->pritomnostUser?->personal_id : null) ?? ''"/>
                    </div>
                </div>
                <p class="small text-muted mb-0">{{ __('Podľa typu sa vyberajú údaje a dokumenty cesty; zmena sa týka aj už založených ciest. Študent a externista uvádzajú bydlisko a prínos cesty a majú Dohodu o náhrade.') }}</p>
            </x-content-section>

            <div class="d-flex justify-content-between">
                @unless($person->is(Auth::user()))
                    <x-button type="button" color="outline-danger" modal="{{ $person->isActive() ? 'deactivate-user' : 'activate-user' }}">{{ $person->isActive() ? __('Deaktivovať účet') : __('Aktivovať účet') }}</x-button>
                @endunless
                <x-button color="danger" class="ml-auto">{{ __('Uložiť údaje') }}</x-button>
            </div>
        </form>
    </x-content-box>

    @can(Permission::ASSIGN_ROLES)
        <x-content-box :title="__('Roly')">
            <form method="POST" action="{{ route('people.roles', $person) }}">
                @csrf
                @method('PUT')
                @foreach(Role::cases() as $role)
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="role-{{ $role->value }}" name="roles[]" value="{{ $role->value }}"
                               @checked($person->accessRoles()->contains($role))>
                        <label class="custom-control-label" for="role-{{ $role->value }}">{{ $role->label() }}</label>
                    </div>
                @endforeach
                @error('roles')<p class="text-danger mt-2 mb-0">{{ $message }}</p>@enderror
                <p class="small text-muted mt-2">{{ __('Sekretariát spracúva cesty, ľudí a nastavenia a dostáva e-maily o cestách. Vedenie vidí všetky cesty bez možnosti zmeny. Admin môže všetko vrátane prideľovania rolí. Vlastné cesty má každý aj bez roly.') }}</p>
                <div class="d-flex justify-content-end"><x-button color="danger">{{ __('Uložiť roly') }}</x-button></div>
            </form>
        </x-content-box>
    @endcan

    <x-modals.activate-user :user="$person"/>
    <x-modals.deactivate-user :user="$person"/>
</x-layout>
