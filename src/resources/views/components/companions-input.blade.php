@use('App\Http\Requests\Trips\TripFormRequest')
@props(['colleagues', 'selected' => []])
@php
    $chosen = array_map('intval', (array) old('companions', $selected));
    $hasError = $errors->has('companions') || $errors->has('companions.*');
@endphp

<div class="form-group">
    {{-- Tells the server the list was offered: a section the user may not change sends nothing at all --}}
    <input type="hidden" name="{{ TripFormRequest::COMPANIONS_LISTED }}" value="1">
    <label for="companions">{{ __('Spolucestujúci') }} <span class="text-muted small">({{ __('nepovinné') }})</span></label>
    <select class="custom-select @if($hasError) is-invalid @endif" name="companions[]" id="companions" multiple size="5"
            aria-describedby="companions-hint">
        @foreach($colleagues as $colleague)
            <option value="{{ $colleague->id }}" @selected(in_array($colleague->id, $chosen, true))>
                {{ $colleague->last_name.' '.$colleague->first_name }}
            </option>
        @endforeach
    </select>
    <small id="companions-hint" class="form-text text-muted">
        {{ __('Kolegovia, ktorí idú na tú istú cestu. Viacerých vyberiete so stlačeným Ctrl (na Macu Cmd).') }}
    </small>
    @if($hasError)
        <p class="invalid-feedback d-block">{{ $errors->first('companions') ?: $errors->first('companions.*') }}</p>
    @endif
</div>
