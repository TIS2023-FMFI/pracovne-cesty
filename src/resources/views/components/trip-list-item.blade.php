@use('App\Enums\Permission')
@use('App\Enums\TripState')
@use('App\Support\SlovakDate')
@use('App\Support\TripListPeriod')
@props(['trip'])

{{-- The whole row opens the trip (stretched link); the name of the traveller lies above it and lists their trips --}}
<div class="position-relative">
    <div class="container my-2 py-2 border-bottom">
        <div class="row">
            <div class="col-5 position-static">
                <div class="row">
                    <div class="col-12 position-static">
                        <a href="{{ route('trip.edit', ['trip' => $trip->id]) }}" class="stretched-link text-dark text-decoration-none font-weight-bold">{{ $trip->sofia_id }}</a>
                    </div>
                    <div class="col-12">
                        @if(Auth::user()->can(Permission::VIEW_ALL_TRIPS))
                            <a href="{{ route('homepage', ['user' => $trip->user_id, 'year' => TripListPeriod::ALL]) }}"
                               class="trip-traveller" title="{{ __('Všetky cesty tohto cestujúceho') }}">{{ $trip->user->first_name.' '.$trip->user->last_name }}</a>:
                        @endif
                            {{ $trip->place }}
                    </div>
                    @if($trip->institution)
                        <div class="col-12 small">{{ $trip->institution }}</div>
                    @endif
                    <div class="col-12">
                        {{ $trip->tripPurpose->local_name }}
                    </div>
                </div>
            </div>
            <div class="col-4">
                <div class="row">
                    <div class="col-12">
                        {{ SlovakDate::date($trip->datetime_start).' - '.SlovakDate::date($trip->datetime_end) }}
                    </div>
                    @if($trip->state == TripState::CONFIRMED)
                        <div class="col-12 text-danger small">
                            {{ __('Správu podať do').': '. SlovakDate::date($trip->reportDueOn()) }}
                        </div>
                    @endif
                </div>
            </div>
            <div class="col-3">
                <x-state-badge :state="$trip->state"/>
            </div>
        </div>
    </div>
</div>

@once
    <style>
        /* Above the stretched link of the row, so that the name is its own link */
        .trip-traveller { position: relative; z-index: 2; }
    </style>
@endonce
