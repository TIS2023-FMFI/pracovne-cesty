<!DOCTYPE html>
<html>
<head>
    <title>{{ __('Upozornenie na podanie správy z cesty') }}</title>
    @include('emails.partials.email_styles')
</head>
<body>
<div class="email-container">
    <div class="content">
        {{ __('Dobrý deň,') }} <br>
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
