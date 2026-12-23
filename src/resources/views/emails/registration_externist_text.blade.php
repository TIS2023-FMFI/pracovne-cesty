@use('App\Enums\Language')
@foreach(Language::cases() as $language)
{{ __('Dobrý deň,', [], $language->value) }}

{{ __('pozývame Vás do systému Pracovné cesty Katedry aplikovanej informatiky FMFI.', [], $language->value) }}
{{ __('Pre registráciu kliknite na tento odkaz:', [], $language->value) }} {{ $messageText }}

{{ __('S pozdravom,', [], $language->value) }}
{{ __('Tím Pracovné Cesty', [], $language->value) }}
@unless($loop->last)

---

@endunless
@endforeach
