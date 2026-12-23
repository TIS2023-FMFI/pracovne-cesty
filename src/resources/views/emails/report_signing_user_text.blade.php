{{ __('Dobrý deň,') }}

{{ __('zastavte sa na sekretariáte podpísať správu o pracovnej ceste alebo si ju vygenerujte v Pracovných cestách a doručte už podpísanú.') }}
{{ $messageText }}

@if($actionUrl)
{{ $actionLabel }}: {{ $actionUrl }}

@endif
{{ __('S pozdravom,') }}
{{ __('Tím Pracovné Cesty') }}
