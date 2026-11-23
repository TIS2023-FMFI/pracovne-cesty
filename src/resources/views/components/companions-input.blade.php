@use('App\Enums\UserStatus')
@use('App\Http\Controllers\BusinessTripController')
@use('App\Models\User')
@props(['traveller', 'selected' => []])
@php
    // Active colleagues; the traveller does not travel along with themselves
    $colleagues = User::where('status', UserStatus::ACTIVE)->whereKeyNot($traveller->id)
        ->orderBy('last_name')->orderBy('first_name')->get();
    $chosen = array_map('intval', (array) old('companions', $selected));
    $hasError = $errors->has('companions') || $errors->has('companions.*');
@endphp

<div class="form-group">
    {{-- Tells the server the list was offered: a section the user may not change sends nothing at all --}}
    <input type="hidden" name="{{ BusinessTripController::COMPANIONS_LISTED }}" value="1">
    <label for="companions">Spolucestujúci <span class="text-muted small">(nepovinné)</span></label>
    <select class="custom-select @if($hasError) is-invalid @endif" name="companions[]" id="companions" multiple size="5"
            aria-describedby="companions-hint">
        @foreach($colleagues as $colleague)
            <option value="{{ $colleague->id }}" @selected(in_array($colleague->id, $chosen, true))>
                {{ $colleague->last_name.' '.$colleague->first_name }}
            </option>
        @endforeach
    </select>
    <small id="companions-hint" class="form-text text-muted">
        Kolegovia, ktorí idú na tú istú cestu. Viacerých vyberiete so stlačeným Ctrl (na Macu Cmd).
    </small>
    @if($hasError)
        <p class="invalid-feedback d-block">{{ $errors->first('companions') ?: $errors->first('companions.*') }}</p>
    @endif
</div>
