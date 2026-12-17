{{ __('Dobrý deň,') }}

{{ __('bola podaná žiadosť o storno cesty. Prosím, skontrolujte a spracujte žiadosť.') }}
{{ $messageText }}

@if($actionUrl)
{{ $actionLabel }}: {{ $actionUrl }}

@endif
{{ __('S pozdravom,') }}
{{ __('Tím Pracovné Cesty') }}
