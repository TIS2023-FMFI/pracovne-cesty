@php
use App\Enums\TripType;
use App\Enums\TripState;
use App\Enums\DocumentType;
use App\Enums\ReceiptKind;
use App\Enums\UserType;
use App\Support\FormDraft;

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
    <a href="{{ $listUrl }}" class="btn btn-sm btn-outline-secondary mb-2">{{ __('Späť na zoznam') }}</a>
    <x-content-box title="{{ $trip->tripPurpose->local_name.' '.$trip->place }}">
        <div class="mb-3">
            <span class="badge badge-pill badge-danger">
            {{ $tripType->label() }}
            </span>
            <span class="badge badge-pill badge-danger">
            {{ __('Stav') }}: {{ $trip->state->label()}}
            </span>
            <span class="badge badge-pill badge-danger">
            {{ __('Identifikátor') }}: {{ $trip->sofia_id}}
            </span>
        </div>

        <div>
            <div class="alert alert-secondary">
                <x-state-badge :state="$tripState"/>
                {{ $tripState->description() }}
            </div>
        </div>

        <form method="POST" action="{{ route('trip.update', ['trip' => $trip->id]) }}" enctype="multipart/form-data"
              @unless($access->readOnly) data-form-draft="{{ FormDraft::tripKey($trip, Auth::user()) }}" @endunless
              x-data="{ withoutReimbursement: {{ old('without_reimbursement', $trip->without_reimbursement) ? 'true' : 'false' }} }">
            @csrf
            @method('PUT')
            <input type="hidden" name="trip_form" value="1">
            {{-- Enter in a field submits with the first button of the form: make that a plain save --}}
            @unless($access->readOnly)
            <button type="submit" hidden aria-hidden="true" tabindex="-1"></button>
            @endunless
            @error('state')
                <div class="alert alert-danger">{{ $message }}</div>
            @enderror

            @if($tripState!=TripState::NEW)
            <x-content-section
                :title="__('Identifikátor')"
                :disabled="! $access->canChangeIdentifier">

                <div class="form-row">
                    <div class="col-md col-12">
                        <x-simple-input name="sofia_id" :label="__('Identifikátor')" :value="old('sofia_id', $trip->sofia_id)"/>
                    </div>
                </div>
            </x-content-section>
            @endif

            <x-content-section
                :title="__('Osobné údaje')"
                :disabled="! $access->canChangePlan">

                <x-traveller-summary :traveller="$trip->user"/>
                <div class="form-row">
                    <div class="col-md-4 col-12">
                        <x-simple-input name="personal_number" :label="__('Osobné číslo')" :readonly="! $access->processesTrips"
                                        :value="$personalNumber"/>
                    </div>
                </div>
                <div class="form-row" x-show="!withoutReimbursement">
                    <div class="col-md-6 col-12">
                        <x-simple-input name="iban" :label="__('Číslo účtu')" :value="$trip->iban ?? ''"/>
                    </div>
                </div>
            </x-content-section>

            <x-content-section
                :disabled="! $access->canChangeItinerary">
                <div class="form-row">
                    <x-content-section
                        class="col-md col-12"
                        :title="__('Začiatok cesty')">

                        <div class="form-row">
                            <div class="col-md col-12">
                                <x-simple-input name="place_start" :label="__('Miesto')" :value="$trip->place_start"/>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md col-12">
                                <x-simple-input name="datetime_start" type="datetime-local" :label="__('Dátum a čas')"
                                                :value="$trip->datetime_start"/>
                            </div>
                        </div>

                        @if($tripType == TripType::FOREIGN && $tripState != TripState::NEW)
                        <div class="form-row">
                            <div class="col-md col-12">
                                <x-simple-input name="datetime_border_crossing_start" type="datetime-local"
                                                :label="__('Dátum a čas prekročenia hraníc')"
                                                :value="$trip->datetime_border_crossing_start ?? ''"/>
                            </div>
                        </div>
                        @endif
                    </x-content-section>

                    <x-content-section
                        class="col-md col-12"
                        :title="__('Koniec cesty')">

                        <div class="form-row">
                            <div class="col-md col-12">
                                <x-simple-input name="place_end" :label="__('Miesto')" :value="$trip->place_end"/>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md col-12">
                                <x-simple-input name="datetime_end" type="datetime-local" :label="__('Dátum a čas')"
                                                :value="$trip->datetime_end"/>
                            </div>
                        </div>

                        @if($tripType == TripType::FOREIGN && $tripState != TripState::NEW)
                        <div class="form-row">
                            <div class="col-md col-12">
                                <x-simple-input name="datetime_border_crossing_end" type="datetime-local"
                                                :label="__('Dátum a čas prekročenia hraníc')"
                                                :value="$trip->datetime_border_crossing_end ?? ''"/>
                            </div>
                        </div>
                        @endif
                    </x-content-section>
                </div>

                <div class="form-row">
                    <div class="col-md-6 col-12">
                        <x-dropdown-input name="transport_id" :label="__('Dopravný prostriedok')" :values="$options->transports"
                                          :selected="$old_transport_id"/>
                    </div>
                </div>
            </x-content-section>

            <x-content-section
                :title="__('Cieľ cesty')"
                :disabled="! $access->canChangePlan">

                <div class="form-row">
                    <div class="col-md col-12">
                        <x-simple-input name="place" :label="__('Miesto')" :value="$trip->place"/>
                    </div>
                    <div class="col-md col-12">
                        <x-simple-input name="institution" :label="__('Inštitúcia')" :value="$trip->institution ?? ''"/>
                    </div>
                    <div class="col-md col-12">
                        <x-dropdown-input name="country_id" :label="__('Štát')" :values="$options->countries"
                                          :selected="$old_country_id"/>
                    </div>
                </div>
                <div class="form-row">
                    <div class="col-md col-12">
                        <x-dropdown-input name="trip_purpose_id" :label="__('Účel cesty')" :values="$options->purposes"
                                          :selected="$trip->trip_purpose_id"/>
                    </div>
                    <div class="col-md col-12">
                        <x-textarea name="purpose_details" :label="__('Špecifikácia účelu')"
                                    :value="$trip->purpose_details ?? ''"></x-textarea>
                    </div>
                </div>
                <div class="form-row">
                    <div class="col-md-6 col-12">
                        <x-companions-input :colleagues="$options->colleagues" :selected="$trip->companions->modelKeys()"/>
                    </div>
                    <div class="col-md-6 col-12 align-self-center">
                        <x-companions-list :trip="$trip"/>
                    </div>
                </div>
            </x-content-section>

            <x-content-section :title="__('Prílohy')">
                <div class="form-row">
                    <div class="col-md col-12">
                        <p>{{ __('Link na udalosť') }}: <a href="{{$trip->event_url ?? ''}}">{{$trip->event_url ?? ''}}</a></p>
                    </div>
                </div>
                <x-trip-attachment :trip="$trip"/>
            </x-content-section>

            @if($tripUserType->statesContribution())
            <x-content-section
                :title="__('Prínos pre fakultu')"
                :disabled="! $access->canChangePlan">

                @foreach($options->contributions as $id => $name)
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
                :title="__('Financovanie')"
                x-data="{reimbursementShow: {{ old('reimbursement', $isReimbursed) ? 'true' : 'false' }} }"
                :disabled="! $access->canChangePlan">

                <x-slot:description>
                    {{ __('V prípade refundácie, prosím, vyberte ako ŠPP prvok 2 ten prvok, z ktorého budú peniaze neskôr vrátené do ŠPP prvku 1. Ako dátum vrátenia peňazí uveďte iba orientačný, predpokladaný dátum.') }}
                </x-slot:description>

                <div class="form-row">
                    <div class="col-12 mb-2">
                        <x-checkbox name="without_reimbursement" value="1" :label="__('Cesta bez náhrady (nič sa nepreplatí, ŠPP prvok netreba)')"
                                    control="withoutReimbursement" :checked="$trip->without_reimbursement"/>
                    </div>
                </div>
                <div class="form-row align-items-center">
                    <div class="col-md col-12" x-show="!withoutReimbursement">
                        <x-dropdown-input name="spp_symbol_id" :label="__('ŠPP prvok 1:')" :values="$options->sppSymbols"
                                          :selected="$old_spp_symbol_id"/>
                        <small class="form-text text-muted">{{ __('Chýba Vám ŠPP prvok? Napíšte sekretariátu.') }}</small>
                    </div>
                    <div class="col-md col-12" x-show="!withoutReimbursement">
                        <x-checkbox name="reimbursement" :label="__('Refundovať')" control="reimbursementShow"
                                    :checked="$isReimbursed"></x-checkbox>
                    </div>
                </div>

                <div x-show="!withoutReimbursement">
                <x-hideable-section control="reimbursementShow">
                    <div class="form-row">
                        <div class="col-md col-12">
                            <x-dropdown-input name="reimbursement_spp_symbol_id" :label="__('ŠPP prvok 2')"
                                              :values="$options->sppSymbols"
                                              :selected="$spp2"/>
                        </div>
                        <div class="col-md col-12">
                            <x-simple-input name="reimbursement_date" type="date" :label="__('Dátum vrátenia peňazí')"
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
                :title="__('Úhrada konferenčného poplatku')"
                x-show="!withoutReimbursement"
                x-data="{conferenceFeeShow: {{ $wantsConferenceFee ? 'true' : 'false' }} }"
                :disabled="! $access->canChangePlan">

                <div class="form-row">
                    <div class="col-md col-12">
                        <x-checkbox name="conference_fee"
                                    :label="__('Mám záujem o úhradu konferenčného poplatku pred cestou priamo z pracoviska')"
                                    control="conferenceFeeShow" :checked="$wantsConferenceFee"></x-checkbox>
                    </div>
                </div>
                <x-hideable-section control="conferenceFeeShow">
                    <div class="form-row">
                        <div class="col-md col-12">
                            <x-simple-input name="organiser_name" type="text" :label="__('Názov organizácie')"
                                            :value="$organiser"/>
                        </div>
                        <div class="col-md col-12">
                            <x-simple-input name="ico" type="text" :label="__('IČO')"
                                            :value="$ico ?? ''"/>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="col-md col-12">
                            <x-simple-input name="organiser_address" type="text" :label="__('Adresa organizácie')"
                                            :value="$address"/>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="col-md col-12">
                            <x-simple-input name="organiser_iban" type="text" :label="__('Číslo účtu organizácie')"
                                            :value="$iban"/>
                        </div>
                        <div class="col-md col-12">
                            <x-simple-input name="amount" type="text" :label="__('Suma')"
                                            :value="$amount"/>
                        </div>
                    </div>

                </x-hideable-section>
            </x-content-section>

            {{-- Outside the fee fieldset: the invoice can still be added after the fee details are locked (O49) --}}
            @if($wantsConferenceFee)
            <x-content-section :title="__('Faktúra k vložnému (nepovinné)')">
                <x-receipt-files :trip="$trip" :kind="ReceiptKind::FEE_INVOICE"/>
            </x-content-section>
            @endif

            @if($tripState->hasTravellerReturned())
            @php
            $expenses = $trip->offeredExpenses();

            $mealsReimbursement = $trip->meals_reimbursement ?? true;
            // A ticked checkbox is posted, an unticked one is not: after a failed submission "absent" means unticked
            // Only a failed submission of THIS form restores the ticks; the note, confirmation and cancellation
            // forms on the same page flash their own old input, which must not untick the stored meals.
            $hasOldInput = old('trip_form') !== null;
            $doesNotWantMeals = $hasOldInput ? old('no_meals_reimbursed') !== null : !$mealsReimbursement;
            @endphp

            @unless($trip->without_reimbursement)
            <x-content-section
                :title="__('Náklady')"
                x-data="{mealsTableHide: {{ $doesNotWantMeals ? 'true' : 'false'}} }"
                :disabled="! $access->canFillInReport">

                @if($tripType == TripType::FOREIGN)
                <x-tooltip
                    :text="__('Pre jeden druh nákladov (napr. Cestovné) prosím zadávajte sumu tak, aby súčet súm v EUR a v cudzej mene spolu hradil celý druh nákladov. Napríklad, ak si nárokujete o preplatenie len v EUR, tak danú sumu už neuvádzajte v cudzej mene.')"
                    icon="question-circle">
                </x-tooltip>
                @endif

                <x-slot:description>
                    {{ __('Ak si preplatenie nejakého druhu nákladov nenárokujete, nezabudnite to, prosím, uviesť. Doklady (bločky, faktúry) sa nahrajú hneď po výbere súboru a pridávajú sa k už nahratým; kým nepodáte správu, nesprávny doklad môžete odstrániť.') }}
                    @if ($tripType == TripType::FOREIGN)
                    {{ __('Pri nákladoch v cudzej mene uveďte aj danú menu.') }}
                    @endif
                </x-slot:description>

                <div class="table-responsive">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>{{ __('Druh nákladov') }}</th>
                            <th>{{ __('Suma v EUR') }}</th>
                            @if ($tripType == TripType::FOREIGN)
                            <th>{{ __('Suma v cudzej mene') }}</th>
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
                                            :checked="$reimburse" :label="__('Nenárokujem si')"></x-checkbox>
                            </td>
                        </tr>
                        @if($receiptKind = ReceiptKind::tryFrom($expenseName))
                        <x-expense-receipts :trip="$trip" :kind="$receiptKind" :columns="$tripType == TripType::FOREIGN ? 4 : 3"/>
                        @endif
                        @endforeach

                        <tr>
                            <td>
                                {{ __('Stravné') }}
                            </td>
                            <td>
                                <x-checkbox name="no_meals_reimbursed" :label="__('Nenárokujem si vôbec')"
                                            :checked="$doesNotWantMeals" control="mealsTableHide"/>
                            </td>
                            <td colspan="2"></td>
                        </tr>
                    </table>
                </div>

                <div class="form-row">
                    <div class="col">
                        <x-simple-input name="expense_estimation"
                                        :label="__('V prípade pozvania druhou stranou odhadnite preplatené výdavky')"
                                        :value="$trip->expense_estimation ?? ''"/>
                    </div>
                </div>

                <x-content-section
                    :title="__('Zrážky zo stravného')"
                    x-show="!mealsTableHide"
                    class="border-bottom-0 pb-0">

                    <x-slot:description>
                        {{ __('Vyberte, prosím, ktoré jedlá si NEŽIADATE preplatiť.') }}
                    </x-slot:description>

                    <div class="table-responsive">
                        <table class="table"
                               x-data="{checkBreakfast: false, checkLunch: false, checkDinner: false}">
                            <thead>
                            <tr>
                                <th>{{ __('Dátum') }}</th>
                                <th>
                                    <x-checkbox name="allBreakfast" data-form-draft-skip control="checkBreakfast" :label="__('Raňajky')"/>
                                </th>
                                <th>
                                    <x-checkbox name="allLunches" data-form-draft-skip control="checkLunch" :label="__('Obed')"/>
                                </th>
                                <th>
                                    <x-checkbox name="allDinners" data-form-draft-skip control="checkDinner" :label="__('Večera')"/>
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
                :title="__('Správa')"
                :disabled="! $access->canFillInReport">

                <x-textarea name="conclusion" :label="__('Výsledky cesty')" :value="$trip->conclusion ?? ''"
                            rows="10"></x-textarea>
            </x-content-section>
            @endif

            @unless($access->readOnly)
            <div class="d-flex justify-content-end">
                @if($access->processesTrips && $tripState == TripState::CONFIRMED)
                    <x-button color="outline-dark" class="mr-2" name="file_report" value="1">{{ __('Podať správu za cestujúceho') }}</x-button>
                @endif
                <x-button>{{ $access->processesTrips ? __('Uložiť úpravy') : __('Potvrdiť údaje') }}</x-button>
            </div>
            @endunless

        </form>
    </x-content-box>

    <x-content-box :title="__('Ďalšie možnosti')">
        @unless($access->readOnly)
        <x-content-section :title="__('Poznámka k ceste')">
            @if($access->processesTrips)
            <x-slot:description>
                @if($trip->note)
                {{ __('Používateľ zadal poznámku k tejto pracovnej ceste') }}: <b>{{$trip->note}}</b>
                @else
                {{ __('K tejto pracovnej ceste nebola pridaná žiadna poznámka.') }}
                @endif
            </x-slot:description>
            @else
            <x-slot:description>
                {{ __('Tu môžete k pracovnej ceste pridať poznámku pre sekretariát, ktorý dostane e-mail, poznámka zostane viditeľná aj pre Vás.') }}
            </x-slot:description>
            <form method="POST" action="{{ route('trip.add-comment', ['trip' => $trip->id]) }}">
                @csrf
                @method('PUT')
                <div class="form-row align-items-end">
                    <div class="col-9">
                        <x-textarea name="note" :label="__('Poznámka')" :value="$trip->note ?? ''"/>
                    </div>
                    <div class="col-3 my-3 ">
                        <x-button>{{ __('Pridať poznámku') }}</x-button>
                    </div>
                </div>
            </form>
            @endif
        </x-content-section>
        @endunless

        @if($access->processesTrips && $tripState == TripState::NEW)
            <x-content-section :title="__('Potvrdenie cesty')">
                <x-slot:description>
                    {{ __('Po zaevidovaní v systéme SOFIA sem vložte identifikátor cesty a potvrdťe ju. Zmeníte tak jej stav.') }}
                </x-slot:description>
                <form method="POST" action="{{ route('trip.confirm', ['trip' => $trip->id]) }}">
                    @csrf
                    @method('PUT')
                    <div class="form-row align-items-end">
                        @if($trip->user->user_type != UserType::EMPLOYEE)
                            <div class="col-4">
                                <x-simple-input name="sofia_id" :label="__('Identifikátor')"></x-simple-input>
                            </div>
                            <div class="col-4">
                                <x-simple-input name="dochadzka_id" :label="__('Osobné č. cestujúceho v systéme Dochádzky (prázdne, ak v Dochádzke nie je)')" :value="$trip->user->personal_id_dochadzka ?? ''"></x-simple-input>
                            </div>
                            <x-tooltip
                                :text="__('Do poľa „Osobné č. cestujúceho v systéme Dochádzky“ zadajte osobné číslo, ktoré patrí cestujúcemu v systéme Prítomnosť na Pracovisku. Dôkladne ho skontrolujte, keďže chybne zadané číslo znemožní správne zapísanie cesty do systému Prítomnosť.')"
                                icon="question-circle">
                            </x-tooltip>
                        @else
                            <div class="col-9">
                                <x-simple-input name="sofia_id" :label="__('Identifikátor')"></x-simple-input>
                            </div>
                        @endif
                        <div class="col-3 my-3 ">
                            <x-button>{{ __('Potvrdiť cestu') }}</x-button>
                        </div>
                </div>
            </form>
        </x-content-section>
        @endif

        @if($access->processesTrips && $tripState == TripState::COMPLETED)
        <x-content-section :title="__('Vyúčtovanie cesty')">
            <x-slot:description>
                {{ __('Tu si môžete označiť, že ste zaevidovali správu a náklady v systéme SOFIA. Zmeníte tak stav cesty na uzavretú.') }}
            </x-slot:description>
            <form method="POST" action="{{ route('trip.close', ['trip' => $trip->id]) }}">
                @csrf
                @method('PUT')
                <div class="form-row align-items-end">
                    <div class="col my-3 ">
                        <x-button>{{ __('Vyúčtovanie vytvorené') }}</x-button>
                    </div>
                </div>
            </form>
        </x-content-section>
        @endif

        @if($access->canRequestCancellation)
        <x-content-section :title="__('Žiadosť o storno')">
            <x-slot:description>
                {{ __('Môžete požiadať o storno pracovnej cesty, musíte však uviesť dôvod storna. Cesta bude stornovaná až po schválení sekretariátom.') }}
            </x-slot:description>
            <form method="POST" action="{{ route('trip.request-cancel', ['trip' => $trip->id]) }}">
                @csrf
                @method('PUT')
                <div class="form-row align-items-end">
                    <div class="col-9">
                        <x-textarea name="cancellation_reason" :label="__('Dôvod storna')"></x-textarea>
                    </div>
                    <div class="col-3 my-3">
                        <x-button color="danger">{{ __('Odoslať žiadosť') }}</x-button>
                    </div>
                </div>
            </form>
        </x-content-section>
        @endif

        @if($access->processesTrips && $tripState != TripState::CANCELLED && !$tripState->hasTravellerReturned())
        <x-content-section :title="__('Stornovanie')">
            <x-slot:description>
                <p>{{ __('Cestu môžete stornovať.') }}</p>
                @if($tripState == TripState::CANCELLATION_REQUEST)
                <p>{{ __('Zadaný dôvod storna od cestujúceho') }}: <b>{{ $trip->cancellation_reason ?? __('prázdny') }}</b></p>
                @endif
            </x-slot:description>
            <form method="POST" action="{{ route('trip.cancel', ['trip' => $trip->id]) }}">
                @csrf
                @method('PUT')
                <div class="form-row align-items-end">
                    <div class="col">
                        <x-button color="danger">{{ __('Stornovať') }}</x-button>
                    </div>
                </div>
            </form>
        </x-content-section>
        @endif

        {{-- The trip form is printable in every state; the official documents once the trip is confirmed --}}
        <x-content-section :title="__('Dokumenty')" id="dokumenty">
            <x-slot:description>
                {{ __('Dokument sa vytvorí z uložených údajov cesty a ostane pri nej tak, ako bol vytvorený. Ak potom cestu zmeníte, vytvorte ho znova. Formulár cesty sa neukladá, vždy obsahuje aktuálne údaje.') }}
            </x-slot:description>

            <div class="mb-3">
                <a class="btn btn-outline-dark rounded-0" href="{{ route('trip.form', $trip) }}">
                    <i class="fa-solid {{ DocumentType::TRIP_FORM->icon() }} mr-2" aria-hidden="true"></i>{{ DocumentType::TRIP_FORM->label() }}
                </a>
                @if($trip->receipts->isNotEmpty() && $tripState != TripState::NEW)
                <a class="btn btn-outline-dark rounded-0" href="{{ route('trip.receipts', $trip) }}">
                    <i class="fa fa-file-archive mr-2" aria-hidden="true"></i>{{ __('Všetky doklady k nákladom (ZIP)') }}
                </a>
                @endif
            </div>

            <x-trip-documents :trip="$trip" :types="$documentTypes"/>
        </x-content-section>


    </x-content-box>

    @if($changes !== null)
        <x-trip-history :changes="$changes"/>
    @endif
</x-layout>
