<!DOCTYPE html>
<html>
<head>
    <title>{{ __('Podpísanie dokumentov pred cestou') }}</title>
    @include('emails.partials.email_styles')
</head>
<body>
<div class="email-container">
    <div class="content">
        {{ __('Dobrý deň,') }} <br>
        {{ __('ak Vám boli pri pracovnej ceste vygenerované dokumenty, zastavte sa na sekretariáte podpísať ich, alebo si ich vytlačte a doručte už podpísané.') }}
        {{ $messageText }}
    </div>
    @include('emails.partials.action_button')
    <div class="footer">
        {{ __('S pozdravom,') }}<br>
        {{ __('Tím Pracovné Cesty') }}
    </div>
</div>
</body>
</html>
