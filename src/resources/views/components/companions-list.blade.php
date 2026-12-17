@props(['trip'])

@if($trip->companions->isNotEmpty())
    <p class="mb-2">{{ __('Spolucestujúci:') }}
        @foreach($trip->companions as $companion)
            @php $theirTrip = $trip->tripOfCompanionAtTheSameTime($companion); @endphp
            @if($theirTrip && Auth::user()->can('view', $theirTrip))
                <a href="{{ route('trip.edit', $theirTrip) }}">{{ $companion->first_name.' '.$companion->last_name }}</a>@if(!$loop->last), @endif
            @else
                {{ $companion->first_name.' '.$companion->last_name }}@if(!$loop->last), @endif
            @endif
        @endforeach
    </p>
@endif
