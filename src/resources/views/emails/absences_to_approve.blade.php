<!DOCTYPE html>
<html>
<head>
    <title>{{ __('Neprítomnosti na schválenie') }}</title>
    @include('emails.partials.email_styles')
</head>
<body>
<div class="email-container">
    <div class="content">
        {{ __('Dobrý deň,') }}<br>
        {{ __('tieto pracovné cesty čakajú na schválenie neprítomnosti:') }}<br><br>
        {!! nl2br(e($messageText)) !!}
    </div>
    @include('emails.partials.action_button', ['actionLabel' => __('Schváliť neprítomnosti')])
    <div class="footer">
        {{ __('S pozdravom,') }}<br>
        {{ __('Tím Pracovné Cesty') }}
    </div>
</div>
</body>
</html>
