<!DOCTYPE html>
<html>
<head>
    <title>Podpis cestovného príkazu</title>
    @include('emails.partials.email_styles')
</head>
<body>
<div class="email-container">
    <div class="content">
        Dobrý deň, <br>
        {!! nl2br(e($messageText)) !!}
    </div>
    @include('emails.partials.action_button')
    <div class="footer">
        S pozdravom,<br>
        Tím Pracovné Cesty
    </div>
</div>
</body>
</html>
