@use('App\Enums\PositionTitle')
@use('App\Support\DocumentSettings')
@props(['staff', 'settings'])

<x-layout>
    <x-content-box title="Nastavenia dokumentov">
        <form method="POST" action="{{ route('document-settings.update') }}">
            @csrf
            @method('PUT')

            <x-content-section title="Funkcionári">
                <x-slot:description>
                    Mená a funkcie, ktoré sa tlačia na Dohodu, Kontrolný list a Platobný príkaz. Zmena platí pre všetky
                    dokumenty vytlačené odteraz.
                </x-slot:description>
                @foreach(PositionTitle::cases() as $position)
                    @php $person = $staff->get($position->value); @endphp
                    <div class="form-row">
                        <div class="col-md-5 col-12">
                            <x-simple-input name="staff[{{ $position->value }}][position_name]" label="Funkcia"
                                            :value="old('staff.'.$position->value.'.position_name', $person?->position_name)"/>
                        </div>
                        <div class="col-md-7 col-12">
                            <x-simple-input name="staff[{{ $position->value }}][incumbent_name]" label="Meno s titulmi"
                                            :value="old('staff.'.$position->value.'.incumbent_name', $person?->incumbent_name)"/>
                        </div>
                    </div>
                    @foreach(['position_name', 'incumbent_name'] as $field)
                        @error('staff.'.$position->value.'.'.$field)
                            <p class="text-danger small">{{ $message }}</p>
                        @enderror
                    @endforeach
                @endforeach
            </x-content-section>

            <x-content-section title="Organizácia">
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

            <x-button>Uložiť nastavenia</x-button>
        </form>
    </x-content-box>
</x-layout>
