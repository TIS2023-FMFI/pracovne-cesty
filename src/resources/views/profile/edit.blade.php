@use('App\Models\TripPreferences')

<x-layout>
    <x-content-box title="Môj profil">
        <form method="POST" action="{{ route('profile.update') }}">
            @csrf
            @method('PUT')

            <x-content-section title="Osobné údaje">
                @if($isKeptByPritomnost)
                    <p class="small text-muted">Meno, e-mail a heslo sa preberajú z Prítomnosti a menia sa tam.</p>
                @endif
                <x-personal-data-fields :person="$person" :is-kept-by-pritomnost="$isKeptByPritomnost"/>
            </x-content-section>

            <x-content-section title="Predvoľby novej cesty">
                <p class="small text-muted">Predvyplnia formulár novej cesty; v každej ceste ich môžete zmeniť. Všetko je nepovinné.</p>
                <div class="form-row">
                    <div class="col-md-4 col-12"><x-simple-input name="place_start" label="Miesto začiatku" :value="$preferences->place_start ?? ''"/></div>
                    <div class="col-md-2 col-6"><x-simple-input name="time_start" type="time" label="Čas začiatku" :value="$preferences->time_start ?? TripPreferences::USUAL_TIME_START"/></div>
                    <div class="col-md-4 col-12"><x-simple-input name="place_end" label="Miesto konca" :value="$preferences->place_end ?? ''"/></div>
                    <div class="col-md-2 col-6"><x-simple-input name="time_end" type="time" label="Čas konca" :value="$preferences->time_end ?? TripPreferences::USUAL_TIME_END"/></div>
                </div>
                <div class="form-row">
                    <div class="col-md-4 col-12">
                        <x-dropdown-input name="transport_id" label="Dopravný prostriedok" :selected="$preferences->transport_id"
                                          :values="$options->transports->prepend('bez predvoľby', '')"/>
                    </div>
                    <div class="col-md-8 col-12">
                        <x-dropdown-input name="spp_symbol_id" label="Obvyklý ŠPP prvok" :selected="$preferences->spp_symbol_id"
                                          :values="$options->sppSymbols->prepend('bez predvoľby', '')"/>
                    </div>
                </div>
            </x-content-section>

            <div class="d-flex justify-content-end"><x-button color="danger">Uložiť profil</x-button></div>
        </form>
    </x-content-box>

    @unless($isKeptByPritomnost)
        <x-content-box title="E-mail a heslo">
            <form method="POST" action="{{ route('profile.login') }}">
                @csrf
                @method('PUT')
                <div class="form-row">
                    <div class="col-md-6 col-12"><x-simple-input name="email" type="email" label="E-mail" :value="$person->email"/></div>
                    <div class="col-md-6 col-12"><x-simple-input name="current_password" type="password" label="Súčasné heslo" autocomplete="current-password"/></div>
                </div>
                <div class="form-row">
                    <div class="col-md-6 col-12"><x-simple-input name="password" type="password" label="Nové heslo (prázdne = nemení sa)" autocomplete="new-password"/></div>
                    <div class="col-md-6 col-12"><x-simple-input name="password_confirmation" type="password" label="Nové heslo ešte raz" autocomplete="new-password"/></div>
                </div>
                <p class="small text-muted">Heslo platí len pre Pracovné cesty, v Prítomnosti sa nezmení.</p>
                <div class="d-flex justify-content-end"><x-button color="danger">Zmeniť</x-button></div>
            </form>
        </x-content-box>
    @endunless
</x-layout>
