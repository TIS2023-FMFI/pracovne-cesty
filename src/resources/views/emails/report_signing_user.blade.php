<!DOCTYPE html>
<html>
<head>
    <title>{{ __('Podpísanie správy') }}</title>
    @include('emails.partials.email_styles')
</head>
<body>
<div class="email-container">
    <div class="content">
        {{ __('Dobrý deň,') }} <br>
        {{ __('zastavte sa na sekretariáte podpísať správu o pracovnej ceste alebo si ju vygenerujte v Pracovných cestách a doručte už podpísanú.') }}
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
