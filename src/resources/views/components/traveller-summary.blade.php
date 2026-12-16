@props(['traveller'])
@use('App\Services\UserProfile')

{{--
    The traveller's data as the profile has them. A trip changes them no more (2B.4); it only asks for what it
    needs and the profile does not have.
--}}
@php
    $address = match (true) {
        Auth::user()->is($traveller) => route('profile.edit'),
        Auth::user()->can('manage', $traveller) => route('people.edit', $traveller),
        default => null,
    };
    $missing = UserProfile::missingForTrip($traveller);
@endphp

<dl class="row mb-2">
    <dt class="col-md-3">{{ __('Meno a priezvisko') }}</dt>
    <dd class="col-md-9">{{ $traveller->nameWithDegrees() }}</dd>
    @unless(in_array('department', $missing, true))
        <dt class="col-md-3">{{ __('Pracovisko') }}</dt>
        <dd class="col-md-9">{{ $traveller->department }}</dd>
    @endunless
    @if(filled($traveller->address))
        <dt class="col-md-3">{{ __('Bydlisko') }}</dt>
        <dd class="col-md-9">{{ $traveller->address }}</dd>
    @endif
</dl>

@if($missing !== [])
    <p class="small text-muted mb-2">{{ __('Tento údaj v profile chýba. Vyplňte ho, uloží sa aj do profilu.') }}</p>
    <div class="form-row">
        @if(in_array('department', $missing, true))
            <div class="col-md-4 col-12"><x-simple-input name="department" :label="__('Pracovisko')"/></div>
        @endif
        @if(in_array('address', $missing, true))
            <div class="col-md col-12"><x-simple-input name="address" :label="__('Bydlisko')"/></div>
        @endif
    </div>
@endif

@if($address !== null)
    <p><a href="{{ $address }}">{{ Auth::user()->is($traveller) ? __('Upraviť v mojom profile') : __('Upraviť na karte človeka') }}</a></p>
@endif
