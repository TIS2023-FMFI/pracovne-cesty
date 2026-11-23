@php
use App\Models\Country;
use App\Models\Transport;
use App\Models\TripPurpose;
use App\Models\Contribution;
use App\Models\SppSymbol;
use App\Enums\TripType;
use App\Enums\TripState;
use App\Enums\DocumentType;
use App\Enums\ReceiptKind;
use App\Enums\SppStatus;
use App\Enums\UserType;
use App\Support\FormDraft;
use Illuminate\Support\Facades\Auth;

$isAdmin = Auth::user()->hasRole('admin');

$sortedCountries = Country::getSortedByTripsCount();
$countries = Country::makeSlovakiaFirst($sortedCountries)->pluck('name', 'id');

$transportQuery = $isAdmin ?
Transport::all() :
Transport::where('user_visible', 1)
->orWhere('id', $trip->transport_id);
$transports = $transportQuery->pluck('name', 'id');

$purposes = TripPurpose::all()->pluck('name', 'id');

$contributions = Contribution::all()->pluck('name', 'id');

$sppSymbolsQuery = SppSymbol::where('status', SppStatus::ACTIVE)->orderBy('spp_symbol', 'ASC');
if ($trip->sppSymbol) {
$sppSymbolsQuery = $sppSymbolsQuery->orWhere('id', $trip->sppSymbol->id);
}
if ($trip->reimbursement) {
$sppSymbolsQuery = $sppSymbolsQuery->orWhere('id', $trip->reimbursement->sppSymbol->id);
}

$spp_symbols = $sppSymbolsQuery
->get()
->mapWithKeys(function ($spp) {
    $details = array_filter([$spp->agency, $spp->acronym]);

    $grantee = $spp->granteeUser
    ? $spp->granteeUser->first_name . ' ' . $spp->granteeUser->last_name
    : 'Unknown';

    if ($spp->granteeUser?->academic_degrees) {
    $grantee .= ' (' . $spp->granteeUser->academic_degrees . ')';
    }

    return [$spp->id => $spp->spp_symbol . ' - ' . (count($details) ? implode(', ', $details) . ', ' : '') . $grantee];
});

$tripType = $trip->type;
$tripState = $trip->state;
$tripUserType = $trip->user->user_type;

$old_transport_id = old('transport_id');
if (is_null($old_transport_id)) $old_transport_id = $trip->transport_id;
$old_country_id = old('country_id');
if (is_null($old_country_id)) $old_country_id = $trip->country_id;
$old_trip_purpose_id = old('trip_purpose_id');
if (is_null($old_trip_purpose_id)) $old_trip_purpose_id = $trip->trip_purpose_id;
$old_spp_symbol_id = old('spp_symbol_id');
if (is_null($old_spp_symbol_id)) $old_spp_symbol_id = $trip->spp_symbol_id;

$old_sofia_id = old('sofia_id');
if (is_null($old_sofia_id)) $old_sofia_id = $trip->sofia_id;
@endphp

<x-layout>
    <a href="{{ $listUrl }}" class="btn btn-sm btn-outline-secondary mb-2">Späť na zoznam</a>
    <x-content-box title="{{ $trip->tripPurpose->name.' '.$trip->place }}">
        <div class="mb-3">
            <span class="badge badge-pill badge-danger">
            {{ $tripType->inSlovak() }}
            </span>
            <span class="badge badge-pill badge-danger">
            Stav: {{ $trip->state->inSlovak()}}
            </span>
            <span class="badge badge-pill badge-danger">
            Identifikátor: {{ $trip->sofia_id}}
            </span>
        </div>

        <div>
            <div class="alert alert-secondary">
                <x-state-badge :state="$tripState"/>
                {{ $tripState->description() }}
            </div>
        </div>

        <form method="POST" action="{{ route('trip.update', ['trip' => $trip->id]) }}" enctype="multipart/form-data"
              data-form-draft="{{ FormDraft::tripKey($trip, Auth::user()) }}"
              x-data="{ withoutReimbursement: {{ old('without_reimbursement', $trip->without_reimbursement) ? 'true' : 'false' }} }">
            @csrf
            @method('PUT')
            <input type="hidden" name="trip_form" value="1">
            {{-- Enter in a field submits with the first button of the form: make that a plain save --}}
            <button type="submit" hidden aria-hidden="true" tabindex="-1"></button>
            @error('state')
                <div class="alert alert-danger">{{ $message }}</div>
            @enderror

            @if($tripState!=TripState::NEW)
            <x-content-section
                title="Identifikátor"
                :disabled="!$isAdmin || $tripState == TripState::CANCELLED">

                <div class="form-row">
                    <div class="col-md col-12">
                        <x-simple-input name="sofia_id" label="Identifikátor" :value="old('sofia_id', $trip->sofia_id)"/>
                    </div>
                </div>
            </x-content-section>
            @endif

            <x-content-section
                title="Osobné údaje"
                :disabled="(!$isAdmin && $tripState != TripState::NEW) || $tripState == TripState::CANCELLED">

                <div class="form-row">
                    <div class="col-md col-12">
                        <x-simple-input name="first_name" label="Meno" :value="$trip->user->first_name"/>
                    </div>
                    <div class="col-md col-12">
                        <x-simple-input name="last_name" label="Priezvisko" :value="$trip->user->last_name"/>
                    </div>
                    <div class="col-md col-12">
                        <x-simple-input name="academic_degrees" label="Tituly pred menom"
                                        :value="$trip->user->academic_degrees ?? ''"/>
                    </div>
                    <div class="col-md col-12">
                        <x-simple-input name="academic_degrees_after" label="Tituly za menom"
                                        :value="$trip->user->academic_degrees_after ?? ''"/>
                    </div>
                </div>

                <div class="form-row">
                    <div class="col-md col-12">
                        <x-simple-input name="address" label="Bydlisko" :value="$trip->user->address ?? ''"/>
                    </div>
                </div>

                <div class="form-row">
                    <div class="col-md col-12">
                        <x-simple-input name="personal_id" label="Osobné číslo" :readonly="!$isAdmin"
                                        :value="$trip->user->personal_id ?? ''"/>
                    </div>
                    <div class="col-md col-12">
                        <x-simple-input name="department" label="Pracovisko" :value="$trip->user->department"/>
                    </div>
                </div>
                <div class="form-row" x-show="!withoutReimbursement">
                    <div class="col-md-6 col-12">
                        <x-simple-input name="iban" label="Číslo účtu" :value="$trip->iban ?? ''"/>
                    </div>
                </div>
            </x-content-section>

            <x-content-section
                :disabled="$tripState == TripState::CANCELLED || (!$isAdmin && $tripState != TripState::CONFIRMED && $tripState != TripState::NEW)">
                <div class="form-row">
                    <x-content-section
                        class="col-md col-12"
                        title="Začiatok cesty">

                        <div class="form-row">
                            <div class="col-md col-12">
                                <x-simple-input name="place_start" label="Miesto" :value="$trip->place_start"/>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md col-12">
                                <x-simple-input name="datetime_start" type="datetime-local" label="Dátum a čas"
                                                :value="$trip->datetime_start"/>
                            </div>
                        </div>

                        @if($tripType == TripType::FOREIGN && $tripState != TripState::NEW)
                        <div class="form-row">
                            <div class="col-md col-12">
                                <x-simple-input name="datetime_border_crossing_start" type="datetime-local"
                                                label="Dátum a čas prekročenia hraníc"
                                                :value="$trip->datetime_border_crossing_start ?? ''"/>
                            </div>
                        </div>
                        @endif
                    </x-content-section>

                    <x-content-section
                        class="col-md col-12"
                        title="Koniec cesty">

                        <div class="form-row">
                            <div class="col-md col-12">
                                <x-simple-input name="place_end" label="Miesto" :value="$trip->place_end"/>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md col-12">
                                <x-simple-input name="datetime_end" type="datetime-local" label="Dátum a čas"
                                                :value="$trip->datetime_end"/>
                            </div>
                        </div>

                        @if($tripType == TripType::FOREIGN && $tripState != TripState::NEW)
                        <div class="form-row">
                            <div class="col-md col-12">
                                <x-simple-input name="datetime_border_crossing_end" type="datetime-local"
                                                label="Dátum a čas prekročenia hraníc"
                                                :value="$trip->datetime_border_crossing_end ?? ''"/>
                            </div>
                        </div>
                        @endif
                    </x-content-section>
                </div>

                <div class="form-row">
                    <div class="col-md-6 col-12">
                        <x-dropdown-input name="transport_id" label="Dopravný prostriedok" :values="$transports"
                                          :selected="$old_transport_id"/>
                    </div>
                </div>
            </x-content-section>

            <x-content-section
                title="Cieľ cesty"
                :disabled="(!$isAdmin && $tripState != TripState::NEW) || $tripState == TripState::CANCELLED">

                <div class="form-row">
                    <div class="col-md col-12">
                        <x-simple-input name="place" label="Miesto" :value="$trip->place"/>
                    </div>
                    <div class="col-md col-12">
                        <x-simple-input name="institution" label="Inštitúcia" :value="$trip->institution ?? ''"/>
                    </div>
                    <div class="col-md col-12">
                        <x-dropdown-input name="country_id" label="Štát" :values="$countries"
                                          :selected="$old_country_id"/>
                    </div>
                </div>
                <div class="form-row">
                    <div class="col-md col-12">
                        <x-dropdown-input name="trip_purpose_id" label="Účel cesty" :values="$purposes"
                                          :selected="$trip->trip_purpose_id"/>
                    </div>
                    <div class="col-md col-12">
                        <x-textarea name="purpose_details" label="Špecifikácia účelu"
                                    :value="$trip->purpose_details ?? ''"></x-textarea>
                    </div>
                </div>
                <div class="form-row">
                    <div class="col-md-6 col-12">
                        <x-companions-input :traveller="$trip->user" :selected="$trip->companions->modelKeys()"/>
                    </div>
                    <div class="col-md-6 col-12 align-self-center">
                        <x-companions-list :trip="$trip"/>
                    </div>
                </div>
            </x-content-section>

            <x-content-section title="Prílohy">
                <div class="form-row">
                    <div class="col-md col-12">
                        <p>Link na udalosť: <a href="{{$trip->event_url ?? ''}}">{{$trip->event_url ?? ''}}</a></p>
                    </div>
                </div>
                @php
                $hasFile = $trip->hasAttachment();
                @endphp
                <div class="form-row">
                    <div class="col-md-6 col-12">
                        <div class="card">
                            <div>
                                <a {{ $hasFile ? 'href=' . route('trip.attachment', ['trip' => $trip->id]) : ''}} class="btn">
                                <i class="fa fa-download mr-2"></i>
                                {{ $hasFile ? $trip->attachmentLabel() : 'Žiadny súbor nebol nahraný' }}
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                @can('replaceAttachment', $trip)
                {{-- belongs to the separate attachment form below the main form (forms cannot be nested) --}}
                <div class="form-row">
                    <div class="col-md-6 col-12">
                        <x-attachment-input label="{{ $hasFile ? 'Nahradiť súbor' : 'Pridať súbor' }}" form="attachment-form"/>
                        <div class="mt-2"><x-button color="outline-dark" form="attachment-form">Nahrať prílohu</x-button></div>
                    </div>
                </div>
                @endcan
            </x-content-section>

            @if($tripUserType->isExternal())
            <x-content-section
                title="Prínos pre fakultu"
                :disabled="(!$isAdmin && $tripState != TripState::NEW) || $tripState == TripState::CANCELLED">

                @foreach($contributions as $id => $name)
                @php
                $contribution = $trip->contributions->where('id', $id)->first();
                $detail = addslashes($contribution->pivot->detail ?? '');
                $checked = $contribution != null;
                @endphp

                <div
                    x-data="{ tripContribution: { checked: {{ $checked ? 'true' : 'false' }}, value: '{{ $detail }}' } }"
                    class="input-group mb-3">
                    <div class="input-group-prepend">
                        <div class="input-group-text">
                            <input
                                type="checkbox"
                                x-model="tripContribution.checked"
                                x-on:change="if (!tripContribution.checked) { tripContribution.value = '' }"
                                name="contribution_{{ $id }}">
                        </div>
                        <span class="input-group-text">{{ $name }}</span>
                    </div>
                    <input type="text" name="contribution_{{ $id }}_detail" x-model="tripContribution.value"
                           class="form-control">
                </div>
                @endforeach

            </x-content-section>
            @endif

            @php
            $isReimbursed = $trip->reimbursement != null;

            if ($isReimbursed)
            {
            $old_reimbursement_spp_symbol_id = old('reimbursement_spp_symbol_id');
            if (is_null($old_reimbursement_spp_symbol_id)) $old_reimbursement_spp_symbol_id = $trip->reimbursement->spp_symbol_id;
            $spp2 = $old_reimbursement_spp_symbol_id;
            }
            else $spp2 = '';

            $reimbursementDate = $isReimbursed ? $trip->reimbursement->reimbursement_date->format('Y-m-d') : '';
            @endphp

            <x-content-section
                title="Financovanie"
                x-data="{reimbursementShow: {{ old('reimbursement', $isReimbursed) ? 'true' : 'false' }} }"
                :disabled="(!$isAdmin && $tripState != TripState::NEW) || $tripState == TripState::CANCELLED">

                <x-slot:description>
                    V prípade refundácie, prosím, vyberte ako <b>ŠPP prvok 2</b> ten prvok, z ktorého budú peniaze
                    neskôr
                    vrátené do <b>ŠPP prvku 1</b>. Ako <b>dátum vrátenia peňazí</b> uveďte iba orientačný, predpokladaný
                    dátum.
                </x-slot:description>

                <div class="form-row">
                    <div class="col-12 mb-2">
                        <x-checkbox name="without_reimbursement" value="1" label="Cesta bez náhrady (nič sa nepreplatí, ŠPP prvok netreba)"
                                    control="withoutReimbursement" :checked="$trip->without_reimbursement"/>
                    </div>
                </div>
                <div class="form-row align-items-center">
                    <div class="col-md col-12" x-show="!withoutReimbursement">
                        <x-dropdown-input name="spp_symbol_id" label="ŠPP prvok 1:" :values="$spp_symbols"
                                          :selected="$old_spp_symbol_id"/>
                        <small class="form-text text-muted">Chýba vám ŠPP prvok? Napíšte sekretariátu.</small>
                    </div>
                    <div class="col-md col-12" x-show="!withoutReimbursement">
                        <x-checkbox name="reimbursement" label="Refundovať" control="reimbursementShow"
                                    :checked="$isReimbursed"></x-checkbox>
                    </div>
                </div>

                <div x-show="!withoutReimbursement">
                <x-hideable-section control="reimbursementShow">
                    <div class="form-row">
                        <div class="col-md col-12">
                            <x-dropdown-input name="reimbursement_spp_symbol_id" label="ŠPP prvok 2"
                                              :values="$spp_symbols"
                                              :selected="$spp2"/>
                        </div>
                        <div class="col-md col-12">
                            <x-simple-input name="reimbursement_date" type="date" label="Dátum vrátenia peňazí"
                                            :value="$reimbursementDate"/>
                        </div>
                    </div>
                </x-hideable-section>
                </div>
            </x-content-section>

            @php
            $wantsConferenceFee = $trip->conference_fee_id != null;
            $organiser = $wantsConferenceFee ? $trip->conferenceFee->organiser_name : '';
            $ico = $wantsConferenceFee ? $trip->conferenceFee->ico : '';
            $address = $wantsConferenceFee ? $trip->conferenceFee->organiser_address : '';
            $iban = $wantsConferenceFee ? $trip->conferenceFee->iban : '';
            $amount = $wantsConferenceFee ? $trip->conferenceFee->amount : '';
            @endphp

            <x-content-section
                title="Úhrada konferenčného poplatku"
                x-show="!withoutReimbursement"
                x-data="{conferenceFeeShow: {{ $wantsConferenceFee ? 'true' : 'false' }} }"
                :disabled="(!$isAdmin && $tripState != TripState::NEW) || $tripState == TripState::CANCELLED">

                <div class="form-row">
                    <div class="col-md col-12">
                        <x-checkbox name="conference_fee"
                                    label="Mám záujem o úhradu konferenčného poplatku pred cestou priamo z pracoviska"
                                    control="conferenceFeeShow" :checked="$wantsConferenceFee"></x-checkbox>
                    </div>
                </div>
                <x-hideable-section control="conferenceFeeShow">
                    <div class="form-row">
                        <div class="col-md col-12">
                            <x-simple-input name="organiser_name" type="text" label="Názov organizácie"
                                            :value="$organiser"/>
                        </div>
                        <div class="col-md col-12">
                            <x-simple-input name="ico" type="text" label="IČO"
                                            :value="$ico ?? ''"/>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="col-md col-12">
                            <x-simple-input name="organiser_address" type="text" label="Adresa organizácie"
                                            :value="$address"/>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="col-md col-12">
                            <x-simple-input name="organiser_iban" type="text" label="Číslo účtu organizácie"
                                            :value="$iban"/>
                        </div>
                        <div class="col-md col-12">
                            <x-simple-input name="amount" type="text" label="Suma"
                                            :value="$amount"/>
                        </div>
                    </div>

                </x-hideable-section>
            </x-content-section>

            {{-- Outside the fee fieldset: the invoice can still be added after the fee details are locked (O49) --}}
            @if($wantsConferenceFee)
            <x-content-section title="Faktúra k vložnému (nepovinné)">
                <x-receipt-files :trip="$trip" :kind="ReceiptKind::FEE_INVOICE"/>
            </x-content-section>
            @endif

            @if($tripState->hasTravellerReturned())
            @php
            $expenses = ['travelling' => 'Cestovné', 'accommodation' => 'Ubytovanie'];

            if ($trip->conferenceFee === null) {
            $expenses['participation'] = 'Vložné';
            }

            if($tripType === TripType::FOREIGN) {
            $expenses = array_merge($expenses, ['insurance' => 'Poistenie', 'advance' => 'Záloha za cestu']);
            }

            $expenses['other'] = 'Iné';

            $mealsReimbursement = $trip->meals_reimbursement ?? true;
            // A ticked checkbox is posted, an unticked one is not: after a failed submission "absent" means unticked
            // Only a failed submission of THIS form restores the ticks; the note, confirmation and cancellation
            // forms on the same page flash their own old input, which must not untick the stored meals.
            $hasOldInput = old('trip_form') !== null;
            $doesNotWantMeals = $hasOldInput ? old('no_meals_reimbursed') !== null : !$mealsReimbursement;
            @endphp

            @unless($trip->without_reimbursement)
            <x-content-section
                title="Náklady"
                x-data="{mealsTableHide: {{ $doesNotWantMeals ? 'true' : 'false'}} }"
                :disabled="$tripState == TripState::CANCELLED || (!$isAdmin && $tripState != TripState::CONFIRMED)">

                @if($tripType == TripType::FOREIGN)
                <x-tooltip
                    text="Pre jeden druh nákladov (napr. Cestovné) prosím zadávajte sumu tak, aby súčet súm v
                        EUR a v cudzej mene spolu hradil celý druh nákladov. Napríklad, ak si nárokujete o preplatenie len v EUR,
                        tak danú sumu už neuvádzajte v cudzej mene."
                    icon="question-circle">
                </x-tooltip>
                @endif

                <x-slot:description>
                    Ak si preplatenie nejakého druhu nákladov nenárokujete, nezabudnite to, prosím, uviesť.
                    Doklady (bločky, faktúry) sa nahrajú hneď po výbere súboru a pridávajú sa k už nahratým; kým
                    nepodáte správu, nesprávny doklad môžete odstrániť.
                    @if ($tripType == TripType::FOREIGN)
                    Pri nákladoch v cudzej mene uveďte aj danú menu.
                    @endif
                </x-slot:description>

                <div class="table-responsive">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Druh nákladov</th>
                            <th>Suma v EUR</th>
                            @if ($tripType == TripType::FOREIGN)
                            <th>Suma v cudzej mene</th>
                            @endif
                            <th></th>
                        </tr>
                        </thead>

                        @foreach($expenses as $expenseName => $label)
                        @php
                        $expense = $trip->{$expenseName . 'Expense'};
                        $amountEur = $expense->amount_eur ?? '';
                        $amountForeign = $expense->amount_foreign ?? '';
                        $reimburse = $expense ? !$expense->reimburse : false;
                        @endphp

                        <tr>
                            <td>{{ $label }}</td>
                            <td>
                                <x-simple-input name="{{ $expenseName }}_expense_eur"
                                                :value="$amountEur ?? ''"></x-simple-input>
                            </td>
                            @if ($tripType == TripType::FOREIGN)
                            <td>
                                <x-simple-input name="{{ $expenseName }}_expense_foreign"
                                                :value="$amountForeign ?? ''"></x-simple-input>
                            </td>
                            @endif

                            <td>
                                <x-checkbox name="{{ $expenseName }}_expense_not_reimburse"
                                            :checked="$reimburse" label="Nenárokujem si"></x-checkbox>
                            </td>
                        </tr>
                        @if($receiptKind = ReceiptKind::tryFrom($expenseName))
                        <x-expense-receipts :trip="$trip" :kind="$receiptKind" :columns="$tripType == TripType::FOREIGN ? 4 : 3"/>
                        @endif
                        @endforeach

                        <tr>
                            <td>
                                Stravné
                            </td>
                            <td>
                                <x-checkbox name="no_meals_reimbursed" label="Nenárokujem si vôbec"
                                            :checked="$doesNotWantMeals" control="mealsTableHide"/>
                            </td>
                            <td colspan="2"></td>
                        </tr>
                    </table>
                </div>

                <div class="form-row">
                    <div class="col">
                        <x-simple-input name="expense_estimation"
                                        label="V prípade pozvania druhou stranou odhadnite preplatené výdavky"
                                        :value="$trip->expense_estimation ?? ''"/>
                    </div>
                </div>

                <x-content-section
                    title="Zrážky zo stravného"
                    x-show="!mealsTableHide"
                    class="border-bottom-0 pb-0">

                    <x-slot:description>
                        Vyberte, prosím, ktoré jedlá si <b>nežiadate</b> preplatiť.
                    </x-slot:description>

                    <div class="table-responsive">
                        <table class="table"
                               x-data="{checkBreakfast: false, checkLunch: false, checkDinner: false}">
                            <thead>
                            <tr>
                                <th>Dátum</th>
                                <th>
                                    <x-checkbox name="allBreakfast" data-form-draft-skip control="checkBreakfast" label="Raňajky"/>
                                </th>
                                <th>
                                    <x-checkbox name="allLunches" data-form-draft-skip control="checkLunch" label="Obed"/>
                                </th>
                                <th>
                                    <x-checkbox name="allDinners" data-form-draft-skip control="checkDinner" label="Večera"/>
                                </th>
                            </tr>
                            </thead>

                            <tbody>
                            @php
                            $mealDeductions = $trip->mealDeductions();
                            $currentDate = clone $trip->datetime_start;
                            $endDate = clone $trip->datetime_end;
                            @endphp
                            @for ($i = 0; $i < $days; $i++)
                            <tr>
                                <td>{{ \App\Support\SlovakDate::date($currentDate) }}</td>

                                @php
                                $isFirstDay = $i == 0;
                                $isLastDay = $i == $days - 1;
                                $currentTime = $currentDate->format('H:i');
                                $endTime = $endDate->format('H:i');

                                $shouldCheckBreakfast = 'false';
                                $shouldCheckLunch = 'false';
                                $shouldCheckDinner = 'false';

                                $startCheckBreakfast = $mealDeductions->isDeducted($i, \App\Enums\Meal::BREAKFAST) ? 'true' : 'false';
                                $startCheckLunch = $mealDeductions->isDeducted($i, \App\Enums\Meal::LUNCH) ? 'true' : 'false';
                                $startCheckDinner = $mealDeductions->isDeducted($i, \App\Enums\Meal::DINNER) ? 'true' : 'false';

                                if ($isFirstDay) {
                                if (strtotime($currentTime) > strtotime('16:00')) {
                                $shouldCheckBreakfast = 'true';
                                $shouldCheckLunch = 'true';
                                } elseif (strtotime($currentTime) > strtotime('12:00')) {
                                $shouldCheckBreakfast = 'true';
                                }
                                } elseif ($isLastDay) {
                                if (strtotime($endTime) < strtotime('11:00')) {
                                $shouldCheckLunch = 'true';
                                $shouldCheckDinner = 'true';
                                } elseif (strtotime($endTime) < strtotime('17:00')) {
                                $shouldCheckDinner = 'true';
                                }
                                } else {
                                $shouldCheckBreakfast = $mealDeductions->isDeducted($i, \App\Enums\Meal::BREAKFAST) ? 'true' : 'false';
                                $shouldCheckLunch = $mealDeductions->isDeducted($i, \App\Enums\Meal::LUNCH) ? 'true' : 'false';
                                $shouldCheckDinner = $mealDeductions->isDeducted($i, \App\Enums\Meal::DINNER) ? 'true' : 'false';
                                }


                                @endphp

                                <td>
                                    <input
                                        type="checkbox"
                                        name="{{ 'b'.$i }}"
                                        x-init="$el.checked = {{ $hasOldInput ? (old('b'.$i) !== null ? 'true' : 'false') : $shouldCheckBreakfast.' || '.$startCheckBreakfast }}"
                                        x-bind:checked="checkBreakfast"
                                        :class="({{ $shouldCheckBreakfast }} && {{ ($isFirstDay || $isLastDay) ? 'true' : 'false' }}) ? 'disabled-checkbox' : ''"
                                        x-bind:readonly="false">
                                </td>
                                <td>
                                    <input
                                        type="checkbox"
                                        name="{{ 'l'.$i }}"
                                        x-init="$el.checked = {{ $hasOldInput ? (old('l'.$i) !== null ? 'true' : 'false') : $shouldCheckLunch.' || '.$startCheckLunch }}"
                                        x-bind:checked="checkLunch"
                                        :class="({{ $shouldCheckLunch }} && {{ ($isFirstDay || $isLastDay) ? 'true' : 'false' }}) ? 'disabled-checkbox' : ''"
                                        x-bind:readonly="false">
                                </td>
                                <td>
                                    <input
                                        type="checkbox"
                                        name="{{ 'd'.$i }}"
                                        x-init="$el.checked = {{ $hasOldInput ? (old('d'.$i) !== null ? 'true' : 'false') : $shouldCheckDinner.' || '.$startCheckDinner }}"
                                        x-bind:checked="checkDinner"
                                        :class="({{ $shouldCheckDinner }} && {{ ($isFirstDay || $isLastDay) ? 'true' : 'false' }}) ? 'disabled-checkbox' : ''"
                                        x-bind:readonly="false">
                                </td>

                                <style>
                                    .disabled-checkbox {
                                        pointer-events: none;
                                        background-color: #e0e0e0;
                                        opacity: 0.6;
                                        cursor: not-allowed;
                                    }
                                </style>


                            </tr>

                            @php $currentDate->modify('+1 day'); @endphp
                            @endfor

                            </tbody>
                        </table>
                    </div>
                </x-content-section>
            </x-content-section>
            @endunless

            <x-content-section
                title="Správa"
                :disabled="$tripState == TripState::CANCELLED || (!$isAdmin && $tripState != TripState::CONFIRMED)">

                <x-textarea name="conclusion" label="Výsledky cesty" :value="$trip->conclusion ?? ''"
                            rows="10"></x-textarea>
            </x-content-section>
            @endif

            <div class="d-flex justify-content-end">
                @if($isAdmin && $tripState == TripState::CONFIRMED)
                    <x-button color="outline-dark" class="mr-2" name="file_report" value="1">Podať správu za cestujúceho</x-button>
                @endif
                <x-button>{{ $isAdmin ? 'Uložiť úpravy' : 'Potvrdiť údaje' }}</x-button>
            </div>

        </form>

        @can('replaceAttachment', $trip)
        <form id="attachment-form" method="POST" action="{{ route('trip.attachment.replace', $trip) }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')
        </form>
        @endcan
    </x-content-box>

    <x-content-box title="Ďalšie možnosti">
        <x-content-section title="Poznámka k ceste">
            @if($isAdmin)
            <x-slot:description>
                @if($trip->note)
                Používateľ zadal poznámku k tejto pracovnej ceste: <b>{{$trip->note}}</b>
                @else
                K tejto pracovnej ceste nebola pridaná žiadna poznámka.
                @endif
            </x-slot:description>
            @else
            <x-slot:description>
                Tu môžete k pracovnej ceste pridať poznámku pre administrátora, ktorý bude upozornený mailom,
                poznámka zostane viditeľná aj pre Vás.
            </x-slot:description>
            <form method="POST" action="{{ route('trip.add-comment', ['trip' => $trip->id]) }}">
                @csrf
                @method('PUT')
                <div class="form-row align-items-end">
                    <div class="col-9">
                        <x-textarea name="note" label="Poznámka" :value="$trip->note ?? ''"/>
                    </div>
                    <div class="col-3 my-3 ">
                        <x-button>Pridať poznámku</x-button>
                    </div>
                </div>
            </form>
            @endif
        </x-content-section>

        @if($isAdmin && $tripState == TripState::NEW)
            <x-content-section title="Potvrdenie cesty">
                <x-slot:description>
                    Po zaevidovaní v systéme SOFIA sem vložte identifikátor cesty a potvrdťe ju. Zmeníte tak jej stav.
                </x-slot:description>
                <form method="POST" action="{{ route('trip.confirm', ['trip' => $trip->id]) }}">
                    @csrf
                    @method('PUT')
                    <div class="form-row align-items-end">
                        @if($trip->user->user_type != UserType::EMPLOYEE)
                            <div class="col-4">
                                <x-simple-input name="sofia_id" label="Identifikátor"></x-simple-input>
                            </div>
                            <div class="col-4">
                                <x-simple-input name="dochadzka_id" label="Osobné č. cestujúceho v systéme Dochádzky (prázdne, ak v Dochádzke nie je)" :value="$trip->user->personal_id_dochadzka ?? ''"></x-simple-input>
                            </div>
                            <x-tooltip
                                text='Do poľa "Osobné č. cestujúceho v systéme Dochádzky" zadajte osobné číslo, ktoré patrí cestujúcemu v systéme Prítomnosť na Pracovisku. Dôkladne ho skontrolujte, keďže chybne zadané číslo znemožní správne zapísanie cesty do systému Prítomnosť.'
                                icon="question-circle">
                            </x-tooltip>
                        @else
                            <div class="col-9">
                                <x-simple-input name="sofia_id" label="Identifikátor"></x-simple-input>
                            </div>
                        @endif
                        <div class="col-3 my-3 ">
                            <x-button>Potvrdiť cestu</x-button>
                        </div>
                </div>
            </form>
        </x-content-section>
        @endif

        @if($isAdmin && $tripState == TripState::COMPLETED)
        <x-content-section title="Vyúčtovanie cesty">
            <x-slot:description>
                Tu si môžete označiť, že ste zaevidovali správu a náklady v systéme SOFIA. Zmeníte tak stav cesty na
                uzavretú.
            </x-slot:description>
            <form method="POST" action="{{ route('trip.close', ['trip' => $trip->id]) }}">
                @csrf
                @method('PUT')
                <div class="form-row align-items-end">
                    <div class="col my-3 ">
                        <x-button>Vyúčtovanie vytvorené</x-button>
                    </div>
                </div>
            </form>
        </x-content-section>
        @endif

        @if(!$isAdmin && in_array($tripState, [TripState::NEW, TripState::CONFIRMED]))
        <x-content-section title="Žiadosť o storno">
            <x-slot:description>
                Môžete požiadať o storno pracovnej cesty, musíte však uviesť dôvod storna. Cesta bude stornovaná až
                po schválení administrátorom.
            </x-slot:description>
            <form method="POST" action="{{ route('trip.request-cancel', ['trip' => $trip->id]) }}">
                @csrf
                @method('PUT')
                <div class="form-row align-items-end">
                    <div class="col-9">
                        <x-textarea name="cancellation_reason" label="Dôvod storna"></x-textarea>
                    </div>
                    <div class="col-3 my-3">
                        <x-button color="danger">Odoslať žiadosť</x-button>
                    </div>
                </div>
            </form>
        </x-content-section>
        @endif

        @if($isAdmin && $tripState != TripState::CANCELLED && !$tripState->hasTravellerReturned())
        <x-content-section title="Stornovanie">
            <x-slot:description>
                <p>Ako administrátor môžete stornovať pracovnú cestu.</p>
                @if($tripState == TripState::CANCELLATION_REQUEST)
                <p>Zadaný dôvod storna od používateľa: <b>{{ $trip->cancellation_reason ?? 'prázdny' }}</b></p>
                @endif
            </x-slot:description>
            <form method="POST" action="{{ route('trip.cancel', ['trip' => $trip->id]) }}">
                @csrf
                @method('PUT')
                <div class="form-row align-items-end">
                    <div class="col">
                        <x-button color="danger">Stornovať</x-button>
                    </div>
                </div>
            </form>
        </x-content-section>
        @endif

        {{-- The trip form is printable in every state; the official documents once the trip is confirmed --}}
        <x-content-section title="Dokumenty na stiahnutie">
            <x-slot:description>
                Tu sa nachádzajú všetky relevantné dokumenty k ceste podľa jej stavu a typu používateľa. Ak v ceste
                urobíte nejaké zmeny, nezabudnite ich vo formulári uložiť, aby ste v dokumentoch vždy mali aktuálne údaje.
            </x-slot:description>

            <div>
                <x-document-export-icon :id="$trip->id" :docType="DocumentType::TRIP_FORM"/>

                @if($tripState != TripState::NEW)
                @if($tripUserType->isExternal())
                <x-document-export-icon :id="$trip->id" :docType="DocumentType::COMPENSATION_AGREEMENT"/>
                @endif

                @if($wantsConferenceFee && !$trip->without_reimbursement)
                <x-document-export-icon :id="$trip->id" :docType="DocumentType::PAYMENT_ORDER"/>
                <x-document-export-icon :id="$trip->id" :docType="DocumentType::CONTROL_SHEET"/>
                @endif

                @if($tripType == TripType::FOREIGN)
                <x-document-export-icon :id="$trip->id" :docType="DocumentType::FOREIGN_TRIP_AFFIDAVIT"/>
                @endif

                @if($trip->receipts->isNotEmpty())
                <a class="btn" href="{{ route('trip.receipts', $trip) }}">
                    <i class="fa fa-file-archive mr-2" aria-hidden="true"></i>Všetky doklady k nákladom (ZIP)
                </a>
                @endif

                @if(in_array($tripState, [TripState::COMPLETED, TripState::CLOSED]))
                @if($tripType == TripType::FOREIGN)
                <x-document-export-icon :id="$trip->id" :docType="DocumentType::FOREIGN_REPORT"/>
                @else
                <x-document-export-icon :id="$trip->id" :docType="DocumentType::DOMESTIC_REPORT"/>
                @endif
                @endif

                @endif
            </div>
        </x-content-section>


    </x-content-box>
</x-layout>
