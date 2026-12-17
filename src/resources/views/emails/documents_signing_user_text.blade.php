{{ __('Dobrý deň,') }}

{{ __('ak Vám boli pri pracovnej ceste vygenerované dokumenty, zastavte sa na sekretariáte podpísať ich, alebo si ich vytlačte a doručte už podpísané.') }}
{{ $messageText }}

@if($actionUrl)
{{ $actionLabel }}: {{ $actionUrl }}

@endif
{{ __('S pozdravom,') }}
{{ __('Tím Pracovné Cesty') }}
