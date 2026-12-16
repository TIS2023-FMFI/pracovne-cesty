@use('App\Enums\Language')
@use('App\Models\TripPreferences')

<x-layout>
    <x-content-box :title="__('Môj profil')">
        <form method="POST" action="{{ route('profile.update') }}">
            @csrf
            @method('PUT')

            <x-content-section :title="__('Osobné údaje')">
                @if($isKeptByPritomnost)
                    <p class="small text-muted">{{ __('Meno, e-mail a heslo sa preberajú z Prítomnosti a menia sa tam.') }}</p>
                @endif
                <x-personal-data-fields :person="$person" :is-kept-by-pritomnost="$isKeptByPritomnost"/>
            </x-content-section>

            <x-content-section :title="__('Jazyk')">
                <div class="form-row">
                    <div class="col-md-6 col-12">
                        <x-dropdown-input name="language" :label="__('Jazyk obrazoviek a e-mailov')" :selected="$person->language?->value"
                                          :values="collect(Language::cases())->mapWithKeys(fn ($language) => [$language->value => $language->ownName()])->prepend(__('podľa prehliadača, e-maily po slovensky'), '')"/>
                    </div>
                </div>
                <p class="small text-muted">{{ __('Úradné dokumenty sú vždy po slovensky.') }}</p>
            </x-content-section>

            <x-content-section :title="__('Predvoľby novej cesty')">
                <p class="small text-muted">{{ __('Predvyplnia formulár novej cesty; v každej ceste ich môžete zmeniť. Všetko je nepovinné.') }}</p>
                <div class="form-row">
                    <div class="col-md-4 col-12"><x-simple-input name="place_start" :label="__('Miesto začiatku')" :value="$preferences->place_start ?? ''"/></div>
                    <div class="col-md-2 col-6"><x-simple-input name="time_start" type="time" :label="__('Čas začiatku')" :value="$preferences->time_start ?? TripPreferences::USUAL_TIME_START"/></div>
                    <div class="col-md-4 col-12"><x-simple-input name="place_end" :label="__('Miesto konca')" :value="$preferences->place_end ?? ''"/></div>
                    <div class="col-md-2 col-6"><x-simple-input name="time_end" type="time" :label="__('Čas konca')" :value="$preferences->time_end ?? TripPreferences::USUAL_TIME_END"/></div>
                </div>
                <div class="form-row">
                    <div class="col-md-4 col-12">
                        <x-dropdown-input name="transport_id" :label="__('Dopravný prostriedok')" :selected="$preferences->transport_id"
                                          :values="$options->transports->prepend(__('bez predvoľby'), '')"/>
                    </div>
                    <div class="col-md-8 col-12">
                        <x-dropdown-input name="spp_symbol_id" :label="__('Obvyklý ŠPP prvok')" :selected="$preferences->spp_symbol_id"
                                          :values="$options->sppSymbols->prepend(__('bez predvoľby'), '')"/>
                    </div>
                </div>
            </x-content-section>

            <div class="d-flex justify-content-end"><x-button color="danger">{{ __('Uložiť profil') }}</x-button></div>
        </form>
    </x-content-box>

    @unless($isKeptByPritomnost)
        <x-content-box :title="__('E-mail a heslo')">
            <form method="POST" action="{{ route('profile.login') }}">
                @csrf
                @method('PUT')
                <div class="form-row">
                    <div class="col-md-6 col-12"><x-simple-input name="email" type="email" :label="__('E-mail')" :value="$person->email"/></div>
                    <div class="col-md-6 col-12"><x-simple-input name="current_password" type="password" :label="__('Súčasné heslo')" autocomplete="current-password"/></div>
                </div>
                <div class="form-row">
                    <div class="col-md-6 col-12"><x-simple-input name="password" type="password" :label="__('Nové heslo (prázdne = nemení sa)')" autocomplete="new-password"/></div>
                    <div class="col-md-6 col-12"><x-simple-input name="password_confirmation" type="password" :label="__('Nové heslo ešte raz')" autocomplete="new-password"/></div>
                </div>
                <p class="small text-muted">{{ __('Heslo platí len pre Pracovné cesty, v Prítomnosti sa nezmení.') }}</p>
                <div class="d-flex justify-content-end"><x-button color="danger">{{ __('Zmeniť') }}</x-button></div>
            </form>
        </x-content-box>
    @endunless
</x-layout>
