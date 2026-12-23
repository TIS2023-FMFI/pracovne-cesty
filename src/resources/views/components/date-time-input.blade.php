{{--
    A date and a time entered separately (#208), sent to the server as one "Y-m-d\TH:i" value under `name`,
    exactly as the former datetime-local field did. The time starts at `defaultTime`, so travellers who do
    not care about the hour leave it there. Without JavaScript the server combines `{name}_date` and
    `{name}_time` itself (StoreTripRequest::combineDateAndTimeFields).
--}}
@props(['name', 'label' => '', 'defaultTime' => '00:00', 'accessibleName' => ''])

@php
    [$date, $time] = array_pad(explode('T', (string) old($name, '')), 2, '');
    $time = $time !== '' ? substr($time, 0, 5) : $defaultTime;
@endphp

<div class="form-group"
     x-data="{ date: @js($date), time: @js($time) }">
    @if($label != '')
        <label for="{{ $name }}_date">{{ $label }}</label>
    @endif
    <div class="d-flex">
        <input class="form-control mr-2 @error($name) is-invalid @enderror" type="date"
               id="{{ $name }}_date" name="{{ $name }}_date" value="{{ $date }}" x-model="date"
               @if($accessibleName != '') aria-label="{{ $accessibleName }} – {{ __('dátum') }}" @endif>
        <input class="form-control @error($name) is-invalid @enderror" type="time" style="max-width: 9rem"
               id="{{ $name }}_time" name="{{ $name }}_time" value="{{ $time }}" x-model="time"
               @if($accessibleName != '') aria-label="{{ $accessibleName }} – {{ __('čas') }}" @endif>
    </div>
    <input type="hidden" name="{{ $name }}" x-bind:value="date && time ? date + 'T' + time : ''"
           value="{{ $date !== '' ? $date.'T'.$time : '' }}">
    @error($name)
        <p class="invalid-feedback d-block">{{ $message }}</p>
    @enderror
</div>
