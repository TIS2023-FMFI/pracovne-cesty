@use('App\Enums\PositionTitle')
@use('App\Models\Staff')
@use('App\Support\DocumentSettings')
@props(['staff', 'settings'])

<x-layout>
    <x-content-box :title="__('Nastavenia dokumentov')">
        <form method="POST" action="{{ route('document-settings.update') }}">
            @csrf
            @method('PUT')

            <x-content-section :title="__('Funkcionári')">
                <x-slot:description>
                    {{ __('Mená a funkcie, ktoré sa tlačia na Dohodu, Kontrolný list a Platobný príkaz. Zmena platí pre všetky dokumenty vytlačené odteraz. Vedeniu katedry chodí aj žiadosť o schválenie neprítomnosti počas cesty v Prítomnosti, preto pri nej treba aj osobné číslo z Prítomnosti.') }}
                </x-slot:description>
                @foreach(PositionTitle::cases() as $position)
                    @php $person = $staff->get($position->value); @endphp
                    <h3 class="h6 mt-3 mb-1">{{ $position->role() }}</h3>
                    <p class="small text-muted mb-1">{{ __('Tlačí sa na') }}: {{ $position->printedOn() }}</p>
                    <div class="form-row">
                        <div class="col-md-5 col-12">
                            <x-simple-input name="staff[{{ $position->value }}][position_name]" :label="__('Funkcia')"
                                            :value="old('staff.'.$position->value.'.position_name', $person?->position_name)"/>
                        </div>
                        <div class="col-md-7 col-12">
                            <x-simple-input name="staff[{{ $position->value }}][incumbent_name]" :label="__('Meno s titulmi')"
                                            :value="old('staff.'.$position->value.'.incumbent_name', $person?->incumbent_name)"/>
                        </div>
                        @if($position === Staff::ABSENCE_APPROVER)
                            <div class="col-md-5 col-12">
                                <x-simple-input name="staff[{{ $position->value }}][personal_id]"
                                                :label="__('Osobné číslo v Prítomnosti (schvaľuje neprítomnosť)')"
                                                :value="old('staff.'.$position->value.'.personal_id', $person?->personal_id)"/>
                            </div>
                        @endif
                    </div>
                    @foreach(['position_name', 'incumbent_name', 'personal_id'] as $field)
                        @error('staff.'.$position->value.'.'.$field)
                            <p class="text-danger small">{{ $message }}</p>
                        @enderror
                    @endforeach
                @endforeach
            </x-content-section>

            <x-content-section :title="__('Organizácia')">
                @foreach(array_keys(DocumentSettings::FIELDS) as $key)
                    <div class="form-row">
                        <div class="col-md-8 col-12">
                            <x-simple-input name="settings[{{ $key }}]" :label="DocumentSettings::label($key)"
                                            :value="old('settings.'.$key, $settings->value($key))"/>
                            @error('settings.'.$key)
                                <p class="text-danger small">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                @endforeach
            </x-content-section>

            <x-button>{{ __('Uložiť nastavenia') }}</x-button>
        </form>
    </x-content-box>
</x-layout>
