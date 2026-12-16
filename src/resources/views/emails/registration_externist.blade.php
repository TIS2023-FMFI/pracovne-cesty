<!DOCTYPE html>
<html>
<head>
    <title>{{ __('Registrácia externistu') }}</title>
    @include('emails.partials.email_styles')
</head>
<body>
<div class="email-container">
    <div class="content">
        {{ __('Dobrý deň,') }} <br>
        {{ __('pozývame Vás do systému Pracovné cesty Katedry aplikovanej informatiky FMFI.') }}
        {{ $messageText }}
    </div>
    <div class="footer">
        {{ __('S pozdravom,') }}<br>
        {{ __('Tím Pracovné Cesty') }}
    </div>
</div>
</body>
</html>
