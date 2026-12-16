@php
    use App\Models\TripPreferences;
    use App\Support\FormDraft;

    $old_country_id = old("country_id");
    $old_transport_id = old("transport_id", $preferences->transport_id);
    $old_trip_purpose_id = old("trip_purpose_id");
    $old_spp_symbol_id = old("spp_symbol_id", $preferences->spp_symbol_id);
    $old_reimbursement_spp_symbol_id = old("reimbursement_spp_symbol_id");

    $userType = $user->user_type;

@endphp

<x-layout>
    <x-content-box :title="__('Nová pracovná cesta')">
        @error('duplicate')
        <p><span style="color: red;">{{ $message }}</span></p>
        @enderror
        @if($travellers !== null)
        {{-- Reloads the page: the form below is filled in with the data of the chosen person --}}
        <form method="GET" action="{{ route('trip.create') }}" class="mb-4">
            <label for="user">{{ __('Pre koho') }}</label>
            <select class="custom-select" name="user" id="user" onchange="this.form.submit();">
                <option value="{{ Auth::id() }}" @selected($user->is(Auth::user()))>{{ __('pre mňa') }}</option>
                @foreach($travellers->except(Auth::id()) as $id => $name)
                    <option value="{{ $id }}" @selected($user->id === $id)>{{ $name }}</option>
                @endforeach
            </select>
            <small class="form-text text-muted">{{ __('Vyberte skôr, než začnete vypĺňať; formulár sa načíta s údajmi vybraného človeka.') }}</small>
        </form>
        @endif
        <form method="POST" action="{{ route('trip.store') }}" enctype="multipart/form-data"
              data-form-draft="{{ FormDraft::newTripKey(Auth::user(), $user) }}"
              x-data="{ withoutReimbursement: {{ old('without_reimbursement') ? 'true' : 'false' }} }">
            @csrf
            <x-simple-input name="target_user" :value="$user->id" hidden/>
            <x-content-section :title="__('Osobné údaje')">
                <x-traveller-summary :traveller="$user"/>
                <div class="form-row">
                    <div class="col-md-4 col-12">
                        <x-simple-input name="personal_number" :label="__('Osobné číslo')" :readonly="true" :value="$personalNumber"/>
                    </div>
                    <div class="col-md-8 col-12" x-show="!withoutReimbursement">
                        <x-simple-input name="iban" :label="__('Číslo účtu')" :value="$user->iban ?? ''"/>
                        <p class="small text-muted">{{ filled($user->iban) ? __('Číslo účtu z profilu. Ak ho tu zmeníte, zmena platí len pre túto cestu.') : __('Uloží sa aj do profilu.') }}</p>
                    </div>
                </div>
            </x-content-section>

            <x-content-section>
                <div class="form-row">
                    <x-content-section
                        :title="__('Začiatok cesty')"
                        class="col-md col-12">
                        <x-simple-input name="place_start" :label="__('Miesto')" :value="$preferences->place_start ?? ''"/>
                        <x-date-time-input name="datetime_start" :label="__('Dátum a čas')" :default-time="$preferences->time_start ?? TripPreferences::USUAL_TIME_START" :accessible-name="__('Začiatok cesty')"/>
                    </x-content-section>

                    <x-tooltip
                        :text="__('Pod pojmom „Koniec cesty“ sa rozumie konkrétne miesto, kde sa Vaša cesta skutočne ukončí (napríklad návrat domov), a nie miesto, kam primárne cestujete za účelom pracovnej cesty. Príklad: „vyrážam z Bratislavy na konferenciu do Viedne, odkiaľ sa potom vrátim priamo domov do Trnavy“. Koniec cesty je v tomto prípade Trnava, zatiaľ čo Viedeň je „Cieľ cesty“, ktorý sa vypĺňa nižšie.')"
                        icon="question-circle">
                    </x-tooltip>

                    <x-content-section
                        :title="__('Koniec cesty')"
                        class="col-md col-12">
                        <x-simple-input name="place_end" :label="__('Miesto')" :value="$preferences->place_end ?? ''"/>
                        <x-date-time-input name="datetime_end" :label="__('Dátum a čas')" :default-time="$preferences->time_end ?? TripPreferences::USUAL_TIME_END" :accessible-name="__('Koniec cesty')"/>
                        <p class="small text-muted d-none" data-end-date-hint role="status">{{ __('Dátum je predvyplnený podľa začiatku cesty. Pri viacdňovej ceste ho zmeňte.') }}</p>
                        <script type="module" src="{{ asset('js/trip-dates.js') }}"></script>
                    </x-content-section>
                </div>

                <div class="form-row">
                    <div class="col-md-6 col-12">
			<x-dropdown-input name="transport_id" :label="__('Dopravný prostriedok')" :values="$options->transports"
                             :selected="$old_transport_id" />
                    </div>
                </div>

            </x-content-section>

            <x-content-section :title="__('Cieľ cesty')">
                <div class="form-row">
                    <div class="col-md col-12">
                        <x-simple-input name="place" :label="__('Miesto')"/>
                    </div>
                    <div class="col-md col-12">
                        <x-simple-input name="institution" :label="__('Inštitúcia')" :placeholder="__('napr. Technická univerzita vo Viedni')"/>
                    </div>
		    <div class="col-md col-12">
                        <x-dropdown-input name="country_id" :label="__('Štát')" :values="$options->countries"
			          :selected="$old_country_id" />
                    </div>

                </div>
                <div class="form-row">
                    <div class="col-md col-12">
			<x-dropdown-input name="trip_purpose_id" :label="__('Účel cesty')" :values="$options->purposes"
                             :selected="$old_trip_purpose_id" />
                    </div>
                    <div class="col-md col-12">
                        <x-textarea name="purpose_details" :label="__('Špecifikácia účelu')"></x-textarea>
                    </div>
                </div>

                <div class="form-row">
                    <div class="col-md-6 col-12">
                        <x-companions-input :colleagues="$options->colleagues"/>
                    </div>
                </div>

                <p class="small text-muted mb-2">{{ __('Vyplňte odkaz na udalosť alebo nahrajte dokument (napr. pozvánku); aspoň jedno je povinné.') }}</p>
                <div class="form-row">
                    <div class="col">
                        <x-simple-input name="event_url" :label="__('Link na udalosť')"/>
                    </div>
                </div>
                <div class="form-row">
                    <div class="col-md-6 col-12">
                        <x-attachment-input/>
                    </div>
                </div>
            </x-content-section>

            @if($userType->statesContribution())
                <x-content-section :title="__('Prínos pre fakultu')">
                    <x-slot:description>
                        {{ __('Označte prínosy pre fakultu, ktoré sa týkajú Vašej pracovnej cesty. Môžete ich aj špecifikovať.') }}
                    </x-slot:description>

                    @foreach($options->contributions as $id => $name)
                        @php
                            $oldContributionDetail = old('contribution_'.$id.'_detail', '');
                        @endphp
                        <div x-data="{ contributionDetail: { checked: {{ old('contribution_'.$id) ? 'true' : 'false' }}, value: {{ \Illuminate\Support\Js::from($oldContributionDetail) }} } }" class="input-group mb-3">
                            <div class="input-group-prepend">
                                <div class="input-group-text">
                                    <input type="checkbox" name="contribution_{{ $id }}" @checked(old('contribution_'.$id)) x-model="contributionDetail.checked" x-on:change="if (!contributionDetail.checked) { contributionDetail.value = '' }">
                                </div>
                                <span class="input-group-text">{{ $name }}</span>
                            </div>
                            <input type="text" name="contribution_{{ $id }}_detail" x-model="contributionDetail.value" class="form-control">
                        </div>
                    @endforeach
                </x-content-section>
            @endif

            @php
                $reimbursementShow = old('reimbursement');
            @endphp
            <x-content-section :title="__('Financovanie')" x-data="{reimbursementShow: {{$reimbursementShow ? 'true' : 'false'}} }">
                <x-slot:description>
                    {{ __('V prípade refundácie, prosím, vyberte ako ŠPP prvok 2 ten prvok, z ktorého budú peniaze neskôr vrátené do ŠPP prvku 1. Ako dátum vrátenia peňazí uveďte iba orientačný, predpokladaný dátum.') }}
                </x-slot:description>
                <div class="form-row">
                    <div class="col-12 mb-2">
                        <x-checkbox name="without_reimbursement" value="1" :label="__('Cesta bez náhrady (nič sa nepreplatí, ŠPP prvok netreba)')"
                                    control="withoutReimbursement"/>
                    </div>
                </div>
                <div class="form-row align-items-center">
                    <div class="col-md col-12" x-show="!withoutReimbursement">
                        <x-dropdown-input name="spp_symbol_id" :label="__('ŠPP prvok 1:')" :values="$options->sppSymbols"
                           :selected="$old_spp_symbol_id" />
                        <small class="form-text text-muted">{{ __('Chýba Vám ŠPP prvok? Napíšte sekretariátu.') }}</small>
                    </div>
                    <div class="col-md col-12" x-show="!withoutReimbursement">
                        <x-checkbox name="reimbursement" :label="__('Refundovať')" control="reimbursementShow"></x-checkbox>
                    </div>
                </div>
                <div x-show="!withoutReimbursement">
                <x-hideable-section control="reimbursementShow">
                    <div class="form-row">
                        <div class="col-md col-12">
                            <x-dropdown-input name="reimbursement_spp_symbol_id" :label="__('ŠPP prvok 2')"
					      :values="$options->sppSymbols"
                                              :selected="$old_reimbursement_spp_symbol_id"/>
                        </div>
                        <div class="col-md col-12">
                            <x-simple-input name="reimbursement_date" type="date" :label="__('Dátum vrátenia peňazí')"/>
                        </div>
                    </div>
                </x-hideable-section>
                </div>

            </x-content-section>

            @php
                $conferenceFeeShow = old('conference_fee');
            @endphp
            <x-content-section :title="__('Úhrada konferenčného poplatku')" x-show="!withoutReimbursement" x-data="{conferenceFeeShow: {{$conferenceFeeShow ? 'true' : 'false'}} }">
                <x-checkbox name="conference_fee" :label="__('Mám záujem o úhradu konferenčného poplatku pred cestou priamo z pracoviska')" control="conferenceFeeShow"/>
                <x-hideable-section control="conferenceFeeShow">
                    <div class="form-row">
                        <div class="col-md col-12">
                            <x-simple-input name="organiser_name" type="text" :label="__('Názov organizácie')"/>
                        </div>
                        <div class="col-md col-12">
                            <x-simple-input name="ico" type="text" :label="__('IČO')"/>
                        </div>
                    </div>
                    <x-simple-input name="organiser_address" type="text" :label="__('Adresa organizácie')"/>
                    <div class="form-row">
                        <div class="col-md col-12">
                            <x-simple-input name="organiser_iban" type="text" :label="__('Číslo účtu organizácie')"/>
                        </div>
                        <div class="col-md col-12">
                            <x-simple-input name="amount" type="text" :label="__('Suma')"/>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="fee_invoices">{{ __('Faktúra alebo výzva na platbu od organizátora (nepovinné)') }}</label>
                        <input type="file" class="form-control-file @error('fee_invoices.*') is-invalid @enderror"
                               id="fee_invoices" name="fee_invoices[]" multiple>
                        @error('fee_invoices.*')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                </x-hideable-section>
            </x-content-section>

            <div class="d-flex justify-content-end">
                <x-button>{{ __('Pridať cestu') }}</x-button>
            </div>

        </form>

    </x-content-box>
</x-layout>
