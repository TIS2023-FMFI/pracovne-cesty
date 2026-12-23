@use('App\Enums\Language')
{{-- The language of somebody without an account is not known, so the invitation is in every language; $messageText is the link --}}
<!DOCTYPE html>
<html>
<head>
    <title>{{ __('Registrácia externistu') }}</title>
    @include('emails.partials.email_styles')
</head>
<body>
<div class="email-container">
    @foreach(Language::cases() as $language)
        <div lang="{{ $language->value }}">
            <div class="content">
                {{ __('Dobrý deň,', [], $language->value) }} <br>
                {{ __('pozývame Vás do systému Pracovné cesty Katedry aplikovanej informatiky FMFI.', [], $language->value) }}<br>
                {{ __('Pre registráciu kliknite na tento odkaz:', [], $language->value) }} <a href="{{ $messageText }}">{{ $messageText }}</a>
            </div>
            <div class="footer">
                {{ __('S pozdravom,', [], $language->value) }}<br>
                {{ __('Tím Pracovné Cesty', [], $language->value) }}
            </div>
        </div>
        @unless($loop->last)<hr>@endunless
    @endforeach
</div>
</body>
</html>
