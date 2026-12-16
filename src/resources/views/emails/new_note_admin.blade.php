<!DOCTYPE html>
<html>
<head>
    <title>{{ __('Nová poznámka pri ceste') }}</title>
    @include('emails.partials.email_styles')
</head>
<body>
<div class="email-container">
    <div class="content">
        {{ __('Dobrý deň,') }} <br>
        {{ __('k jednej z ciest bola pridaná nová poznámka.') }} <br>
        {!! nl2br(e($messageText)) !!}
    </div>
    @include('emails.partials.action_button')
    <div class="footer">
        {{ __('S pozdravom,') }}<br>
        {{ __('Tím Pracovné Cesty') }}
    </div>
</div>
</body>
</html>
