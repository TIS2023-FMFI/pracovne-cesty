@php use Illuminate\Support\Facades\Auth; @endphp

<!DOCTYPE html>
<html lang="sk">

<head>
    <meta charset="UTF-8"/>
    <meta http-equiv="X-UA-Compatible" content="IE=edge"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>

    <title>Pracovné cesty KAI</title>
    <link rel="icon" type="image/x-icon" href="{{asset('images/favicon.ico')}}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.3.1/dist/css/bootstrap.min.css"
          integrity="sha384-ggOyR0iXCbMQv3Xipma34MD+dH/1fQ784/j6cY/iJTQUOhcWr7x9JvoRxT2MZw1T" crossOrigin="anonymous">
    <link rel="stylesheet" href="{{asset('css/style.css')}}">

    <script src="https://code.jquery.com/jquery-3.3.1.slim.min.js" integrity="sha384-q8i/X+965DzO0rT7abK41JStQIAqVgRVzpbzo5smXKp4YfRvH+8abtTE1Pi6jizo" crossOrigin="anonymous"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.3.1/dist/js/bootstrap.min.js" integrity="sha384-JjSmVgyd0p3pXB1rRibZUAYoIIy6OrQ6VrjIEaFf/nJGzIxFDsf4x0xIM+B07jRM" crossOrigin="anonymous"></script>
    <script src="https://kit.fontawesome.com/d99df24710.js" crossOrigin="anonymous"></script>
    @auth
    <script type="module" src="{{ asset('js/form-draft.js') }}"></script>
    @endauth
</head>

<body class="d-flex flex-column min-vh-100" @if(session(\App\Support\FormDraft::SAVED_FLASH)) data-form-draft-saved @endif>
    <div class="header-top-panel sticky-top">
        <div class="container d-flex flex-wrap justify-content-between py-2 align-items-center">
                @auth
                    {{-- Main links stay in reach while scrolling (UX 7.1: no more scrolling to the top to move on) --}}
                    <nav class="d-flex flex-wrap align-items-center" aria-label="Hlavné menu">
                        <a class="text-white mr-3" href="{{ route('homepage') }}">Cesty</a>
                        <a class="text-white mr-3" href="{{ route('trip.create') }}">Nová cesta</a>
                        @role('admin')
                            <a class="text-white mr-3" href="{{ route('homepage', ['filter' => 'unconfirmed']) }}">Nepotvrdené</a>
                            <a class="text-white mr-3" href="{{ route('homepage', ['filter' => 'unaccounted']) }}">Nevyúčtované</a>
                            <a class="text-white mr-3" href="{{ route('spp.manage') }}">ŠPP prvky</a>
                            <a class="text-white mr-3" href="{{ route('document-settings.edit') }}">Nastavenia dokumentov</a>
                        @endrole
                        <a class="text-white mr-3" href="{{ route('instructions') }}">Návod</a>
                    </nav>
                    <div class="d-flex align-items-center ml-auto">
                    <span class="text-white mx-2">Prihlásený ako: <b>{{Auth::user()->first_name.' '.Auth::user()->last_name}}</b></span>
                    <form method="POST" action="{{ route('user.logout') }}" data-form-draft-logout>
                        @csrf
                        <button class="btn btn-sm btn-danger">
                            <i class="text-white fa-solid fa-right-to-bracket"></i>
                        </button>
                    </form>
                    </div>
                @else
                    <div class="d-flex flex-wrap align-items-center ml-auto">
                    <form class="form-inline" method="POST" action="{{ route('user.login') }}">
                        @csrf
                        <div class="form-group mx-2">
                            <input
                                class="form-control form-control-sm"
                                placeholder="Prihlasovacie meno"
                                name="username"
                                id="username"
                                required/>
                        </div>

                        <div class="form-group mx-2">
                            <input
                                class="form-control form-control-sm"
                                placeholder="Heslo"
                                type="password"
                                name="password"
                                id="password"
                                required/>
                        </div>

                        <div class="form-group ml-2 mr-3">
                            <button class="btn btn-sm btn-danger">
                                <i class="text-white fa-solid fa-right-to-bracket"></i>
                            </button>
                        </div>
                    </form>
                    <a
                        class="text-white link"
                        href=""
                        data-toggle="modal"
                        data-target="#forgot-password">Zabudnuté heslo?</a>
                    </div>
                    <x-modals.forgot-password/>
                @endauth
        </div>
    </div>

    <header class="header">
        <img class="hidden-image" src="{{asset('images/dai-header.jpg')}}" alt="cover">
        <div class="container py-3">
            <a href="{{ route('homepage') }}" class="text-decoration-none">
                <h1 class="text-white text-uppercase header-h1 d-inline-flex">Pracovné cesty</h1>
                @if(Auth::check() && Auth::user()->hasRole('admin'))
                    <span class="badge badge-pill badge-danger">Administrátor</span>
                @endif
                <h2 class="text-white text-uppercase">Katedra aplikovanej informatiky</h2>
            </a>
        </div>

    </header>

    <main class="container my-3 mb-5">
        {{$slot}}
    </main>

    <footer class="mt-auto bg-dark">
        <div class="container">
            <p class="my-3 text-white">Projekt tímov z Tvorby informačných systémov pre Katedru aplikovanej informatiky FMFI UK, 2023/2024 a 2024/2025</p>
        </div>
    </footer>

    <x-flash-message/>
</body>

</html>
