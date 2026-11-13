<!DOCTYPE html>
<html>
<head>
    <title>Storno cesty</title>
    @include('emails.partials.email_styles')
</head>
<body>
<div class="email-container">
    <div class="content">
        Vážený používateľ, <br>
        {{ $messageText }}
    </div>
    @include('emails.partials.action_button')
    <div class="footer">
        S pozdravom,<br>
        Tím Pracovné Cesty
    </div>
</div>
</body>
</html>
